<?php

declare(strict_types=1);

use App\Book\BookRepository;
use App\Book\BookUpdate;
use App\Book\CoverSource;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Cover\PhotoStorage;
use App\Database\Db;
use App\Enrichment\CatalogHit;
use App\Enrichment\Enricher;
use App\Enrichment\Job;
use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;
use Tester\Assert;
use Tests\Helpers\FakeCatalog;
use Tests\Helpers\FakeClock;
use Tests\Helpers\FakeRecognizer;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

const PhotoPath = 'anton/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg';

/** @return array{Db, BookRepository, CoverCandidateRepository, CategoryRepository} */
function world(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock;

	return [$db, new BookRepository($db, $clock), new CoverCandidateRepository($db), new CategoryRepository($db, $clock)];
}

/** @param array{Db, BookRepository, CoverCandidateRepository, CategoryRepository} $world */
function enricher(array $world, FakeRecognizer $recognizer, FakeCatalog $catalog): Enricher
{
	[$db, $books, $covers, $categories] = $world;

	return new Enricher($db, $books, $categories, $covers, $recognizer, $catalog, new PhotoStorage('/tmp/knihobox-none', $db, new FakeClock), new JobQueue($db, new FakeClock), new \Tests\Helpers\MemoryLogger);
}

/** @param array{Db, BookRepository, CoverCandidateRepository, CategoryRepository} $world */
function claimJob(array $world, int $bookId, JobKind $kind): Job
{
	$queue = new JobQueue($world[0], new FakeClock);
	$queue->enqueue($bookId, $kind);

	return $queue->claimNext() ?? throw new RuntimeException('Fronta je prázdná.');
}

/** @return list<CatalogHit> */
function saturninHits(): array
{
	return [
		new CatalogHit('v1', 'Saturnin', ['Zdeněk Jirotka'], 2022, 'https://books.google.com/books/content?id=v1'),
		new CatalogHit('v2', 'Saturnin', ['Zdeněk Jirotka'], 2008, null),
		new CatalogHit('v3', 'Saturnin', ['Zdeněk Jirotka'], 1990, 'https://books.google.com/books/content?id=v3'),
		new CatalogHit('v4', 'Saturnin', ['Zdeněk Jirotka'], 1990, 'https://books.google.com/books/content?id=v3'),
	];
}

test('photo book gets title author category covers', function (): void {
	$world = world();
	[, $books, $covers, $categories] = $world;
	$date = \App\Book\ReadDate::fromParts(\App\Book\DatePrecision::Day, 2026, 12, 22);
	$id = $books->create(new \App\Book\NewBook(\App\Profile\Profile::Anton, \App\Book\BookList::Read, \App\Book\BookSource::Photo, null, null, $date, false, PhotoPath));
	$recognizer = FakeRecognizer::book('Saturnin', 'Román', 'Zdeněk Jirotka');
	enricher($world, $recognizer, new FakeCatalog(saturninHits()))->process(claimJob($world, $id, JobKind::RecognizePhoto));

	$book = $books->get($id);
	Assert::same('Saturnin', $book->title);
	Assert::same('Zdeněk Jirotka', $book->author);
	Assert::same($categories->findByName('Román')?->id, $book->categoryId);
	$candidates = $covers->forBook($id);
	Assert::same(['https://books.google.com/books/content?id=v1', 'https://books.google.com/books/content?id=v3'], array_map(fn($c) => $c->url, $candidates));
	Assert::same(CoverSource::Candidate, $book->coverSource);
	Assert::same($candidates[0]->id, $book->coverCandidateId);
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same('photo', $recognizer->calls[0][0]);
	Assert::true(str_ends_with((string) $recognizer->calls[0][1], PhotoPath));
});

test('text book is described by its title and author', function (): void {
	$world = world();
	[, $books] = $world;
	$id = Fixtures::readBook($books, 'Saturnin', 'Jirotka');
	$recognizer = FakeRecognizer::book('Saturnin', 'Román', 'Zdeněk Jirotka');
	$catalog = new FakeCatalog(saturninHits());
	enricher($world, $recognizer, $catalog)->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same([['describe', 'Saturnin', 'Jirotka']], $recognizer->calls);
	Assert::same([['Saturnin', 'Zdeněk Jirotka']], $catalog->searches);
	Assert::same('Zdeněk Jirotka', $books->get($id)->author);
});

test('category matched case insensitively', function (): void {
	$world = world();
	[$db, $books] = $world;
	$id = Fixtures::readBook($books);
	enricher($world, FakeRecognizer::book('Saturnin', 'román'), new FakeCatalog)->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same(13, $db->fetchField('SELECT COUNT(*) FROM category'));
});

test('unknown category created', function (): void {
	$world = world();
	[$db, $books, , $categories] = $world;
	$id = Fixtures::readBook($books, 'Básně', 'Vymyšlený Básník');
	enricher($world, FakeRecognizer::book('Básně', 'Poezie'), new FakeCatalog)->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same(14, $db->fetchField('SELECT COUNT(*) FROM category'));
	$poezie = $categories->findByName('Poezie') ?? throw new RuntimeException('Kategorie chybí.');
	Assert::true($poezie->createdByAi);
	Assert::same($poezie->id, $books->get($id)->categoryId);
});

test('locked fields survive', function (): void {
	$world = world();
	[, $books, $covers] = $world;
	$id = Fixtures::readBook($books, 'Můj název', 'Zdeněk Jirotka', photo: PhotoPath);
	$books->update($id, (new BookUpdate)->cover(CoverSource::Photo)->lock(LockableField::Title, LockableField::Cover));
	enricher($world, FakeRecognizer::book('Saturnin', 'Román', 'Zdeněk Jirotka'), new FakeCatalog(saturninHits()))->process(claimJob($world, $id, JobKind::EnrichText));
	$book = $books->get($id);
	Assert::same('Můj název', $book->title);
	Assert::same(CoverSource::Photo, $book->coverSource);
	Assert::same([], $covers->forBook($id));
	Assert::notNull($book->categoryId);
	Assert::same(EnrichmentStatus::Done, $book->status);
});

test('author spelling from catalog', function (): void {
	$world = world();
	[, $books] = $world;
	$id = Fixtures::readBook($books, 'Sněhulák', null);
	$hits = [new CatalogHit('n1', 'Sněhulák', ['Jo Nesbø'], 2010, null)];
	enricher($world, FakeRecognizer::book('Sněhulák', 'Detektivka a thriller', 'Jo Nesbo'), new FakeCatalog($hits))->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same('Jo Nesbø', $books->get($id)->author);
});

test('different catalog author is ignored', function (): void {
	$world = world();
	[, $books] = $world;
	$id = Fixtures::readBook($books, 'Hluboká práce', null);
	$hits = [new CatalogHit('x', 'Hluboká práce', ['Kim Scottová'], 2010, null)];
	enricher($world, FakeRecognizer::book('Hluboká práce', 'Produktivita', 'Cal Newport'), new FakeCatalog($hits))->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same('Cal Newport', $books->get($id)->author);
});

test('missing author taken from catalog', function (): void {
	$world = world();
	[, $books] = $world;
	$id = Fixtures::readBook($books, 'Saturnin', null);
	enricher($world, FakeRecognizer::book('Saturnin', 'Román'), new FakeCatalog(saturninHits()))->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same('Zdeněk Jirotka', $books->get($id)->author);
});

test('no cover falls back to photo', function (): void {
	$world = world();
	[, $books] = $world;
	$id = Fixtures::readBook($books, 'Saturnin', null, photo: PhotoPath);
	enricher($world, FakeRecognizer::book('Saturnin', 'Román'), new FakeCatalog([new CatalogHit('v2', 'Saturnin', [], null, null)]))->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same(CoverSource::Photo, $books->get($id)->coverSource);
});

test('no cover and no photo gives none', function (): void {
	$world = world();
	[, $books] = $world;
	$id = Fixtures::readBook($books, 'Saturnin', null);
	enricher($world, FakeRecognizer::book('Saturnin', 'Román'), new FakeCatalog)->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::same(CoverSource::None, $books->get($id)->coverSource);
});

test('candidates capped at eight', function (): void {
	$world = world();
	[, $books, $covers] = $world;
	$id = Fixtures::readBook($books, 'Saturnin', null);
	$hits = array_map(fn(int $i) => new CatalogHit("v$i", 'Saturnin', [], 2000 + $i, "https://books.google.com/books/content?id=v$i"), range(1, 10));
	enricher($world, FakeRecognizer::book('Saturnin', 'Román'), new FakeCatalog($hits))->process(claimJob($world, $id, JobKind::EnrichText));
	Assert::count(8, $covers->forBook($id));
});
