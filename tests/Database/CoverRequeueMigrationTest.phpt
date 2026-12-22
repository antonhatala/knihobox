<?php

declare(strict_types=1);

use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\DatePrecision;
use App\Book\NewBook;
use App\Book\ReadDate;
use App\Database\MigrationRunner;
use App\Database\PdoSqliteDb;
use App\Database\Row;
use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;
use App\Profile\Profile;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\Fixtures;

require __DIR__ . '/../bootstrap.php';

test('every titled book gets a cover search once', function (): void {
	$dir = sys_get_temp_dir() . '/knihobox-requeue-' . bin2hex(random_bytes(6));
	mkdir($dir);
	$migrations = glob(__DIR__ . '/../../migrations/*.sql') ?: [];
	sort($migrations, SORT_STRING);
	$requeue = array_pop($migrations) ?? throw new LogicException('missing');
	Assert::same('004_requeue_covers.sql', basename($requeue));
	foreach ($migrations as $file) {
		copy($file, $dir . '/' . basename($file));
	}

	$db = new PdoSqliteDb((string) tempnam(sys_get_temp_dir(), 'knihobox-test-'));
	$runner = new MigrationRunner($db, $dir);
	$runner->run();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$queue = new JobQueue($db, $clock);
	$plain = Fixtures::readBook($books, 'Vymyšlená kniha');
	$enriching = Fixtures::readBook($books, 'Jiná kniha');
	$queue->enqueue($enriching, JobKind::EnrichText);
	$untitled = $books->create(new NewBook(Profile::Anton, BookList::Read, BookSource::Photo, null, null, ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12), false, 'anton/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg'));
	$queue->enqueue($untitled, JobKind::RecognizePhoto);

	$db->execute("UPDATE book SET source = 'import', locked_fields = '[\"title\",\"cover\",\"category\"]' WHERE id = ?", [$plain]);
	$db->execute("UPDATE book SET locked_fields = '[\"cover\"]' WHERE id = ?", [$enriching]);
	copy($requeue, $dir . '/' . basename($requeue));
	Assert::same(['004_requeue_covers'], $runner->run());
	$kinds = [];
	foreach ($db->fetchAll('SELECT book_id, kind FROM job ORDER BY book_id') as $row) {
		$kinds[Row::int($row['book_id'])] = Row::string($row['kind']);
	}

	Assert::same([$plain => 'find_covers', $enriching => 'enrich_text', $untitled => 'recognize_photo'], $kinds);
	Assert::same([\App\Book\LockableField::Title, \App\Book\LockableField::Category], $books->get($plain)->lockedFields);
	Assert::same([\App\Book\LockableField::Cover], $books->get($enriching)->lockedFields);
});
