<?php

declare(strict_types=1);

use App\Book\BookEdit;
use App\Book\BookEditor;
use App\Book\BookRepository;
use App\Book\LockableField;
use App\Book\EnrichmentStatus;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Cover\CoverFiles;
use App\Cover\CoverFinder;
use App\Cover\CoverOrigin;
use App\Cover\CoverRefresher;
use App\Cover\Edition;
use App\Cover\PhotoStorage;
use App\Enrichment\Enricher;
use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;
use App\Enrichment\PermanentEnrichmentException;
use App\Enrichment\RetryableEnrichmentException;
use App\Enrichment\RetryPolicy;
use App\Enrichment\Worker;
use Tester\Assert;
use Tests\Helpers\FakeCatalog;
use Tests\Helpers\FakeClock;
use Tests\Helpers\FakeImageServer;
use Tests\Helpers\FakeIsbnLookup;
use Tests\Helpers\FakeLibrary;
use Tests\Helpers\FakeRecognizer;
use Tests\Helpers\MemoryLogger;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

const CoverIsbn = '9788000000008';

/**
 * @param list<FakeIsbnLookup> $lookups
 * @return array{Worker, BookRepository, JobQueue, FakeClock, \App\Database\Db, MemoryLogger}
 */
function workerWith(FakeRecognizer $recognizer, ?FakeCatalog $catalog = null, array $lookups = []): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$queue = new JobQueue($db, $clock);
	$logger = new MemoryLogger;
	$catalog ??= new FakeCatalog;
	$enricher = new Enricher($db, $books, new CategoryRepository($db, $clock), $recognizer, $catalog, new PhotoStorage('/tmp/knihobox-none', $db, $clock), $queue, $logger);
	$files = new CoverFiles(sys_get_temp_dir() . '/knihobox-worker-' . bin2hex(random_bytes(6)), new FakeImageServer(['https://d/1' => FakeImageServer::cover('https://d/1')]));
	$finder = new CoverFinder($catalog, new FakeLibrary([new Edition(CoverIsbn, 2014)]), $files, $logger, $lookups);
	$covers = new CoverRefresher($db, $books, new CoverCandidateRepository($db), $finder, $queue, $files);

	return [new Worker($queue, $enricher, $covers, $books, $logger), $books, $queue, $clock, $db, $logger];
}

function editorFor(\App\Database\Db $db, BookRepository $books, JobQueue $queue): BookEditor
{
	return new BookEditor($books, $queue, new CoverCandidateRepository($db));
}

test('retry then fail', function (): void {
	[$worker, $books, $queue, $clock, $db] = workerWith(new FakeRecognizer(new RetryableEnrichmentException('Claude: HTTP 529')));
	$id = Fixtures::readBook($books);
	$queue->enqueue($id, JobKind::EnrichText);
	for ($i = 0; $i < RetryPolicy::MaxAttempts; $i++) {
		Assert::same(1, $worker->runOnce());
		Assert::same(0, $worker->runOnce());
		$clock->advance('+2 hours');
	}
	Assert::same(EnrichmentStatus::Failed, $books->get($id)->status);
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('permanent fails immediately', function (): void {
	[$worker, $books, $queue, , $db] = workerWith(new FakeRecognizer(new PermanentEnrichmentException('Obálku nejde přečíst.')));
	$id = Fixtures::readBook($books);
	$queue->enqueue($id, JobKind::EnrichText);
	Assert::same(1, $worker->runOnce());
	Assert::same(EnrichmentStatus::Failed, $books->get($id)->status);
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('unexpected error is logged and retried', function (): void {
	[$worker, $books, $queue, , $db, $logger] = workerWith(new FakeRecognizer(new LogicException('chyba v kódu')));
	$id = Fixtures::readBook($books);
	$queue->enqueue($id, JobKind::EnrichText);
	Assert::same(1, $worker->runOnce());
	Assert::same(EnrichmentStatus::Pending, $books->get($id)->status);
	Assert::same(1, $db->fetchField('SELECT attempts FROM job'));
	Assert::count(1, $logger->problems());
	Assert::contains('chyba v kódu', $logger->problems()[0]);
});

test('run once is idempotent after done', function (): void {
	[$worker, $books, $queue] = workerWith(FakeRecognizer::book('Saturnin', 'Román', 'Zdeněk Jirotka'));
	$id = Fixtures::readBook($books);
	$queue->enqueue($id, JobKind::EnrichText);
	Assert::same(2, $worker->runOnce());
	Assert::same(EnrichmentStatus::Done, $books->get($id)->status);
	Assert::same(0, $worker->runOnce());
});

test('edit during recognition wins', function (): void {
	$recognizer = FakeRecognizer::book('Malý princ', 'Román', 'Antoine de Saint-Exupéry');
	[$worker, $books, $queue, , $db] = workerWith($recognizer);
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$queue->enqueue($id, JobKind::EnrichText);
	$fantasy = (new CategoryRepository($db, new FakeClock))->findByName('Fantasy')?->id;
	$recognizer->duringCall = static function () use ($db, $books, $queue, $id, $fantasy): void {
		$book = $books->get($id);
		editorFor($db, $books, $queue)->apply($book, new BookEdit('Malý princ a jiné příběhy', 'A. de Saint-Exupéry', $fantasy, $book->readDate, false, null));
	};
	$worker->runOnce();
	$book = $books->get($id);
	Assert::same('Malý princ a jiné příběhy', $book->title);
	Assert::same('A. de Saint-Exupéry', $book->author);
	Assert::same($fantasy, $book->categoryId);
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same(0, \App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM job')));
});

test('category chosen during recognition stays', function (): void {
	$recognizer = FakeRecognizer::book('Malý princ', 'Román', 'Antoine de Saint-Exupéry');
	[$worker, $books, $queue, , $db] = workerWith($recognizer);
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$queue->enqueue($id, JobKind::EnrichText);
	$fantasy = (new CategoryRepository($db, new FakeClock))->findByName('Fantasy')?->id;
	$recognizer->duringCall = static function () use ($db, $books, $queue, $id, $fantasy): void {
		$book = $books->get($id);
		editorFor($db, $books, $queue)->apply($book, new BookEdit((string) $book->title, $book->author, $fantasy, $book->readDate, false, null));
	};
	$worker->runOnce();
	$book = $books->get($id);
	Assert::same('Malý princ', $book->title);
	Assert::same($fantasy, $book->categoryId);
	Assert::same([LockableField::Category], $book->lockedFields);
});

test('catalog failure keeps what Claude recognized', function (): void {
	[$worker, $books, $queue, , $db, $logger] = workerWith(FakeRecognizer::book('Malý princ', 'Román', 'Antoine de Saint-Exupéry'), new FakeCatalog(new RetryableEnrichmentException('Google Books: HTTP 403')));
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$queue->enqueue($id, JobKind::EnrichText);
	Assert::same(2, $worker->runOnce());
	$book = $books->get($id);
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same('Malý princ', $book->title);
	Assert::same('Antoine de Saint-Exupéry', $book->author);
	Assert::notNull($book->categoryId);
	Assert::same(\App\Book\CoverSource::None, $book->coverSource);
	Assert::same(0, \App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM job')));
	Assert::count(2, $logger->problems());
	Assert::contains("Katalog pro knihu {$id}", $logger->problems()[0]);
	Assert::contains('HTTP 403', $logger->problems()[0]);
	Assert::contains("Obálky pro knihu {$id}: Google Books: HTTP 403", $logger->problems()[1]);
});

test('failures are logged', function (): void {
	[$worker, $books, $queue, $clock, , $logger] = workerWith(new FakeRecognizer(new RetryableEnrichmentException('Claude: HTTP 529')));
	$id = Fixtures::readBook($books);
	$queue->enqueue($id, JobKind::EnrichText);
	$worker->runOnce();
	Assert::count(1, $logger->problems());
	Assert::contains("Doplnění knihy {$id}, pokus 1: Claude: HTTP 529", $logger->problems()[0]);
	Assert::contains('warning', $logger->problems()[0]);

	[$worker, $books, $queue, , , $logger] = workerWith(new FakeRecognizer(new PermanentEnrichmentException('Obálku nejde přečíst.')));
	$id = Fixtures::readBook($books);
	$queue->enqueue($id, JobKind::EnrichText);
	$worker->runOnce();
	Assert::count(1, $logger->problems());
	Assert::contains("Doplnění knihy {$id} se nepodařilo: Obálku nejde přečíst.", $logger->problems()[0]);
});

test('recognition then covers', function (): void {
	$lookup = new FakeIsbnLookup(CoverOrigin::Dobrovsky, [CoverIsbn => 'https://d/1']);
	[$worker, $books, $queue, , $db] = workerWith(FakeRecognizer::book('Malý princ', 'Román', 'Antoine de Saint-Exupéry'), null, [$lookup]);
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$queue->enqueue($id, JobKind::EnrichText);
	Assert::same(2, $worker->runOnce());
	$book = $books->get($id);
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same(\App\Book\CoverSource::Candidate, $book->coverSource);
	Assert::same(0, \App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM job')));
});

test('cover search failure still finishes the book', function (): void {
	$lookup = new FakeIsbnLookup(CoverOrigin::Dobrovsky, new LogicException('chyba v kódu'));
	[$worker, $books, $queue, , $db, $logger] = workerWith(FakeRecognizer::book('Malý princ', 'Román'), null, [$lookup]);
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$queue->enqueue($id, JobKind::EnrichText);
	$worker->runOnce();
	Assert::same(EnrichmentStatus::Done, $books->get($id)->status);
	Assert::same(0, \App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM job')));
	Assert::count(1, $logger->problems());
	Assert::contains("Obálky pro knihu {$id} selhaly: LogicException: chyba v kódu", $logger->problems()[0]);
});

test('activity is logged', function (): void {
	$lookup = new FakeIsbnLookup(CoverOrigin::Dobrovsky, [CoverIsbn => 'https://d/1']);
	[$worker, $books, $queue, , , $logger] = workerWith(FakeRecognizer::book('Malý princ', 'Román', 'Antoine de Saint-Exupéry'), null, [$lookup]);
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$queue->enqueue($id, JobKind::EnrichText);
	$worker->runOnce();
	Assert::contains("info: Úloha enrich_text pro knihu {$id}, pokus 1.", $logger->lines);
	Assert::contains("info: Doplnění knihy {$id} hotovo.", $logger->lines);
	Assert::contains("info: Úloha find_covers pro knihu {$id}, pokus 1.", $logger->lines);
	Assert::contains("info: Obálky pro knihu {$id}: vybraná obálka dobrovsky.", $logger->lines);
});
