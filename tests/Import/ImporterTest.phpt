<?php

declare(strict_types=1);

use App\Book\Book;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\CoverSource;
use App\Book\DatePrecision;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Database\Db;
use App\Import\ImportException;
use App\Import\Importer;
use App\Profile\Profile;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{Importer, BookRepository, CategoryRepository, CoverCandidateRepository, Db} */
function importWorld(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$categories = new CategoryRepository($db, $clock);
	$covers = new CoverCandidateRepository($db);

	return [new Importer($db, $books, $categories, $covers, $clock, new App\Enrichment\JobQueue($db, $clock)), $books, $categories, $covers, $db];
}

function rowsJson(): string
{
	return (string) file_get_contents(__DIR__ . '/../fixtures/import/rows.json');
}

/**
 * @param list<Book> $books
 * @return list<?string>
 */
function titles(array $books): array
{
	return array_map(static fn(Book $book): ?string => $book->title, $books);
}

test('imports in reading order', function (): void {
	[$importer, $books] = importWorld();
	Assert::same(4, $importer->import(Profile::Anton, rowsJson()));
	$timeline = $books->timeline(Profile::Anton);
	Assert::same(['Třetí vymyšlená', 'Druhá vymyšlená', 'První vymyšlená', 'Starší vymyšlená'], titles($timeline));
	foreach ($timeline as $book) {
		Assert::same(EnrichmentStatus::Done, $book->status);
		Assert::same(BookSource::Import, $book->source);
		Assert::same(DatePrecision::Year, $book->readDate?->precision);
		Assert::same([LockableField::Title, LockableField::Author, LockableField::Category, LockableField::Cover], $book->lockedFields);
	}

	Assert::same(2024, $timeline[0]->readDate?->year());
	Assert::same(2023, $timeline[3]->readDate?->year());
	Assert::same([], $books->timeline(Profile::Anna));
});

test('first cover candidate is chosen', function (): void {
	[$importer, $books, , $covers] = importWorld();
	$importer->import(Profile::Anton, rowsJson());
	$first = $books->timeline(Profile::Anton)[2];
	$candidates = $covers->forBook($first->id);
	Assert::same(['https://books.google.com/books/content?id=vym1', 'https://books.google.com/books/content?id=vym2'], array_map(static fn($c) => $c->url, $candidates));
	Assert::same(CoverSource::Candidate, $first->coverSource);
	Assert::same($candidates[0]->id, $first->coverCandidateId);
	Assert::same(CoverSource::None, $books->timeline(Profile::Anton)[0]->coverSource);
});

test('cover search queued for every book', function (): void {
	[$importer, , , , $db] = importWorld();
	$count = $importer->import(Profile::Anton, rowsJson());
	Assert::same($count, App\Database\Row::int($db->fetchField("SELECT COUNT(*) FROM job WHERE kind = 'find_covers'")));
	Assert::same(0, App\Database\Row::int($db->fetchField("SELECT COUNT(*) FROM job WHERE kind <> 'find_covers'")));
});

test('second import rejected', function (): void {
	[$importer, $books, , , $db] = importWorld();
	$importer->import(Profile::Anton, rowsJson());
	Assert::exception(static fn() => $importer->import(Profile::Anton, rowsJson()), ImportException::class, 'Import už proběhl.');
	Assert::count(4, $books->timeline(Profile::Anton));
	Assert::same(4, App\Database\Row::int($db->fetchField("SELECT count FROM import_run WHERE profile = 'anton'")));
	Assert::same(4, $importer->import(Profile::Anna, str_replace('"profile": "anton"', '"profile": "anna"', rowsJson())));
});

test('file for another profile rejected', function (): void {
	[$importer, $books, , , $db] = importWorld();
	Assert::exception(static fn() => $importer->import(Profile::Anna, rowsJson()), ImportException::class, 'Soubor patří jinému profilu.');
	Assert::same([], $books->timeline(Profile::Anna));
	Assert::same(0, App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM import_run')));
});

test('creates missing category', function (): void {
	[$importer, $books, $categories] = importWorld();
	$before = count($categories->all());
	$importer->import(Profile::Anton, rowsJson());
	Assert::count($before + 1, $categories->all());
	$ships = $categories->findByName('Lodě a moře');
	Assert::notNull($ships);
	Assert::same('knihy o lodích a moři', $ships?->phrase);
	$timeline = $books->timeline(Profile::Anton);
	Assert::same($ships?->id, $timeline[0]->categoryId);
	Assert::same($categories->findByName('Román')?->id, $timeline[1]->categoryId);
	Assert::null($timeline[3]->categoryId);
});

test('invalid json rejected', function (): void {
	foreach ([
		'není json',
		'[{"year": 2024, "position": 1, "title": "Dobrá", "listedTitle": "Dobrá"}]',
		'{"profile": "anton", "books": []}',
		'{"profile": "anton"}',
		'{"profile": "anton", "books": {"year": 2024}}',
		'[]',
		'{"profile": "anton", "books": [{"year": 2024, "position": 1, "title": "", "listedTitle": "x"}]}',
		'{"profile": "anton", "books": [{"year": 2024, "position": 1, "title": "Dobrá", "listedTitle": "Dobrá"}, {"year": "rok", "position": 2, "title": "Zlá", "listedTitle": "Zlá"}]}',
		'{"profile": "anton", "books": [{"year": 2024, "position": 1, "title": "Dobrá", "listedTitle": "Dobrá"}, {"year": 1066, "position": 2, "title": "Dávná", "listedTitle": "Dávná"}]}',
		'{"profile": "anton", "books": [{"year": 2024, "position": 1, "title": "Dobrá", "listedTitle": "Dobrá"}, {"year": 2027, "position": 2, "title": "Budoucí", "listedTitle": "Budoucí"}]}',
		'{"profile": "anton", "books": [{"year": 2024, "position": 1, "title": "Dobrá", "listedTitle": "Dobrá", "covers": [{"url": "javascript:alert(1)", "volumeId": "x"}]}]}',
	] as $json) {
		[$importer, $books, , , $db] = importWorld();
		Assert::exception(static fn() => $importer->import(Profile::Anton, $json), ImportException::class, 'Soubor nejde načíst.');
		Assert::same([], $books->timeline(Profile::Anton));
		Assert::same(0, App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM import_run')));
	}
});

test('unfinished imported', function (): void {
	[$importer, $books] = importWorld();
	$importer->import(Profile::Anton, rowsJson());
	$third = $books->timeline(Profile::Anton)[0];
	Assert::same('Třetí vymyšlená', $third->title);
	Assert::true($third->unfinished);
	Assert::same(3, $books->countFinished(Profile::Anton));
});

test('was imported', function (): void {
	[$importer] = importWorld();
	Assert::false($importer->wasImported(Profile::Anton));
	$importer->import(Profile::Anton, rowsJson());
	Assert::true($importer->wasImported(Profile::Anton));
	Assert::false($importer->wasImported(Profile::Anna));
});
