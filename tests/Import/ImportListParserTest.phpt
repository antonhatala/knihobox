<?php

declare(strict_types=1);

use App\Import\ImportListParser;
use App\Import\ListedBook;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

/** @return list<ListedBook> */
function parsed(string $fixture): array
{
	return (new ImportListParser)->parse((string) file_get_contents(__DIR__ . "/../fixtures/import/$fixture.md"));
}

test('numbered with authors', function (): void {
	$books = parsed('numbered');
	Assert::count(5, $books);
	Assert::equal(new ListedBook(2025, 1, 'Kniha A', 'Autor A', false), $books[0]);
	Assert::equal(new ListedBook(2025, 2, 'Kniha B', 'Autor B', true), $books[1]);
	Assert::equal(new ListedBook(2024, 1, 'Starší kniha', 'Autor H', false), $books[4]);
});

test('several authors and asterisks in titles', function (): void {
	$books = parsed('numbered');
	Assert::same('Kn*ha s hvězdičkou', $books[2]->title);
	Assert::same('Autor C, Autorka D', $books[2]->author);
	Assert::same('Do pr****, vymyšlený název', $books[3]->title);
	Assert::same('Autor E, Autor F, Autor G', $books[3]->author);
});

test('plain titles under year', function (): void {
	$books = parsed('plain');
	Assert::count(4, $books);
	Assert::equal(new ListedBook(2023, 1, 'Kniha C', null, false), $books[0]);
	Assert::equal(new ListedBook(2023, 2, 'Kniha D', null, false), $books[1]);
	Assert::equal(new ListedBook(2023, 3, 'Kniha E', null, true), $books[2]);
	Assert::equal(new ListedBook(2022, 1, 'Kniha F.', null, false), $books[3]);
});

test('ignores headings', function (): void {
	foreach (parsed('plain') as $book) {
		Assert::notContains('Seznam', $book->title);
		Assert::notContains('Co jsem', $book->title);
	}

	Assert::same([], (new ImportListParser)->parse("# Seznam\nCo jsem přečetla\n\n"));
});

test('markdown bullets and windows line endings', function (): void {
	$books = (new ImportListParser)->parse("### 2021\r\n- Odrážka - **Autor**\r\n* Hvězdička\r\n");
	Assert::equal([new ListedBook(2021, 1, 'Odrážka', 'Autor', false), new ListedBook(2021, 2, 'Hvězdička', null, false)], $books);
});
