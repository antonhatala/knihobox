<?php

declare(strict_types=1);

use App\Category\CategoryRepository;
use App\Enrichment\CatalogHit;
use App\Enrichment\PermanentEnrichmentException;
use App\Import\ImportPreparer;
use App\Import\ListedBook;
use Tester\Assert;
use Tests\Helpers\FakeCatalog;
use Tests\Helpers\FakeClock;
use Tests\Helpers\FakeRecognizer;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

function preparer(FakeRecognizer $recognizer, FakeCatalog $catalog): ImportPreparer
{
	$db = TestDatabase::create();

	return new ImportPreparer($recognizer, $catalog, new CategoryRepository($db, new FakeClock));
}

test('uses catalog author', function (): void {
	$hits = [
		new CatalogHit('n1', 'Sněhulák', ['Jo Nesbø'], 2010, 'https://books.google.com/books/content?id=n1'),
		new CatalogHit('n2', 'Sněhulák', ['Jo Nesbø'], 2015, null),
		new CatalogHit('n3', 'Sněhulák', ['Jo Nesbø'], 2019, 'https://books.google.com/books/content?id=n3'),
	];
	$recognizer = FakeRecognizer::book('Sněhulák', 'Detektivka a thriller', 'Jo Nesbo');
	$rows = preparer($recognizer, new FakeCatalog($hits))->prepare([new ListedBook(2025, 3, 'Snehulak', 'Jo Nesbo', true)]);
	Assert::count(1, $rows);
	$row = $rows[0];
	Assert::same(2025, $row->year);
	Assert::same(3, $row->position);
	Assert::same('Sněhulák', $row->title);
	Assert::same('Jo Nesbø', $row->author);
	Assert::same('Detektivka a thriller', $row->category);
	Assert::same('detektivka a thriller knihy', $row->categoryPhrase);
	Assert::true($row->unfinished);
	Assert::same('Snehulak', $row->listedTitle);
	Assert::same('Jo Nesbo', $row->listedAuthor);
	Assert::null($row->error);
	Assert::same([
		['url' => 'https://books.google.com/books/content?id=n1', 'volumeId' => 'n1', 'publishedYear' => 2010],
		['url' => 'https://books.google.com/books/content?id=n3', 'volumeId' => 'n3', 'publishedYear' => 2019],
	], $row->covers);
	Assert::same([['describe', 'Snehulak', 'Jo Nesbo']], $recognizer->calls);
});

test('failure keeps the listed book', function (): void {
	$rows = preparer(new FakeRecognizer(new PermanentEnrichmentException('Nejde přečíst.')), new FakeCatalog)->prepare([new ListedBook(2023, 1, 'Kniha C', null, false)]);
	Assert::same('Kniha C', $rows[0]->title);
	Assert::null($rows[0]->author);
	Assert::null($rows[0]->category);
	Assert::same('Nejde přečíst.', $rows[0]->error);
	Assert::same([], $rows[0]->covers);
});

test('row survives json round trip', function (): void {
	$rows = preparer(FakeRecognizer::book('Saturnin', 'Román', 'Zdeněk Jirotka'), new FakeCatalog)->prepare([new ListedBook(2024, 2, 'Saturnin', 'Jirotka', false)]);
	$json = json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
	$decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
	$first = is_array($decoded) && is_array($decoded[0] ?? null) ? $decoded[0] : [];
	Assert::equal($rows[0], \App\Import\ImportRow::fromArray($first));
});
