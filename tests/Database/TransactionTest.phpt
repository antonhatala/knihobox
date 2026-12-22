<?php

declare(strict_types=1);

use Tester\Assert;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

test('nested transaction joins the outer one', function (): void {
	$db = TestDatabase::create();
	$db->transaction(function () use ($db): void {
		$db->execute("INSERT INTO import_run (profile, imported_at, count) VALUES ('anton', '2026-12-22T12:00:00+01:00', 1)");
		$db->transaction(static fn() => $db->execute("INSERT INTO import_run (profile, imported_at, count) VALUES ('anna', '2026-12-22T12:00:00+01:00', 2)"));
	});
	Assert::same(2, App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM import_run')));
});

test('failure inside nested transaction rolls back everything', function (): void {
	$db = TestDatabase::create();
	Assert::exception(static fn() => $db->transaction(function () use ($db): void {
		$db->execute("INSERT INTO import_run (profile, imported_at, count) VALUES ('anton', '2026-12-22T12:00:00+01:00', 1)");
		$db->transaction(static function (): void {
			throw new RuntimeException('Vnitřní chyba.');
		});
	}), RuntimeException::class, 'Vnitřní chyba.');
	Assert::same(0, App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM import_run')));
});
