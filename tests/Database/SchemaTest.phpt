<?php

declare(strict_types=1);

use App\Database\Db;
use Tester\Assert;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @param array<string, scalar|null> $overrides */
function insertBook(Db $db, array $overrides = []): int
{
	$row = $overrides + [
		'profile' => 'anton',
		'list' => 'read',
		'title' => 'Kniha',
		'author' => 'Autor',
		'read_on' => '2026-11-12',
		'read_precision' => 'day',
		'unfinished' => 0,
		'status' => 'done',
		'source' => 'manual',
		'cover_source' => 'none',
		'created_at' => '2026-12-22T12:00:00+01:00',
		'updated_at' => '2026-12-22T12:00:00+01:00',
	];
	$columns = implode(', ', array_keys($row));
	$marks = implode(', ', array_fill(0, count($row), '?'));
	$db->execute("INSERT INTO book ({$columns}) VALUES ({$marks})", array_values($row));

	return $db->lastInsertId();
}

test('seed has thirteen categories and no Ostatní', function (): void {
	$db = TestDatabase::create();
	Assert::same(13, $db->fetchField('SELECT COUNT(*) FROM category'));
	Assert::same(0, $db->fetchField("SELECT COUNT(*) FROM category WHERE name = 'Ostatní'"));
	Assert::same('romány', $db->fetchField("SELECT phrase FROM category WHERE name = 'Román'"));
});

test('book rejects unknown profile', function (): void {
	$db = TestDatabase::create();
	Assert::exception(static fn() => insertBook($db, ['profile' => 'eva']), PDOException::class);
});

test('read book requires date and precision', function (): void {
	$db = TestDatabase::create();
	Assert::exception(static fn() => insertBook($db, ['read_on' => null]), PDOException::class);
	Assert::exception(static fn() => insertBook($db, ['read_precision' => null]), PDOException::class);
	Assert::type('int', insertBook($db, ['list' => 'wish', 'read_on' => null, 'read_precision' => null]));
});

test('one active share token per profile', function (): void {
	$db = TestDatabase::create();
	$db->execute("INSERT INTO wish_share (profile, token, created_at) VALUES ('anton', 'a', '2026-12-22')");
	Assert::exception(
		static fn() => $db->execute("INSERT INTO wish_share (profile, token, created_at) VALUES ('anton', 'b', '2026-12-22')"),
		PDOException::class,
	);
	$db->execute("UPDATE wish_share SET revoked_at = '2026-12-22' WHERE token = 'a'");
	$db->execute("INSERT INTO wish_share (profile, token, created_at) VALUES ('anton', 'b', '2026-12-22')");
	Assert::same(2, $db->fetchField('SELECT COUNT(*) FROM wish_share'));
});

test('deleting book cascades', function (): void {
	$db = TestDatabase::create();
	$id = insertBook($db, ['list' => 'wish', 'read_on' => null, 'read_precision' => null]);
	$db->execute("INSERT INTO job (book_id, kind, attempts, run_after, created_at) VALUES (?, 'enrich_text', 0, 1798000000, '2026-12-22')", [$id]);
	$db->execute("INSERT INTO cover_candidate (book_id, url, position) VALUES (?, 'https://books.google.com/x', 0)", [$id]);
	$db->execute("INSERT INTO reservation (book_id, visitor_hash, created_at) VALUES (?, 'h', 1798000000)", [$id]);
	$db->execute('DELETE FROM book WHERE id = ?', [$id]);
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM cover_candidate'));
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM reservation'));
});

test('one job per book', function (): void {
	$db = TestDatabase::create();
	$id = insertBook($db);
	$db->execute("INSERT INTO job (book_id, kind, attempts, run_after, created_at) VALUES (?, 'enrich_text', 0, 1798000000, '2026-12-22')", [$id]);
	Assert::exception(
		static fn() => $db->execute("INSERT INTO job (book_id, kind, attempts, run_after, created_at) VALUES (?, 'recognize_photo', 0, 1798000000, '2026-12-22')", [$id]),
		PDOException::class,
	);
});
