<?php

declare(strict_types=1);

use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\BookUpdate;
use App\Book\DatePrecision;
use App\Book\NewBook;
use App\Book\ReadDate;
use App\Category\CategoryRepository;
use App\Profile\Profile;
use App\Stats\StatsCalculator;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{StatsCalculator, BookRepository, CategoryRepository} */
function stats(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock('2026-12-22T12:00:00+01:00');

	return [new StatsCalculator($db, new CategoryRepository($db, $clock), $clock), new BookRepository($db, $clock), new CategoryRepository($db, $clock)];
}

function addBooks(BookRepository $books, int $year, int $count, ?int $categoryId = null, bool $unfinished = false, Profile $profile = Profile::Anton): void
{
	for ($i = 0; $i < $count; $i++) {
		$id = Fixtures::readBook($books, "Kniha $year/$i", null, $profile, ReadDate::fromParts(DatePrecision::Month, $year, 1 + $i % 12), $unfinished);
		if ($categoryId !== null) {
			$books->update($id, (new BookUpdate)->category($categoryId));
		}
	}
}

function categoryId(CategoryRepository $categories, string $name): int
{
	return ($categories->findByName($name) ?? throw new RuntimeException($name))->id;
}

test('totals and average', function (): void {
	[$calculator, $books, $categories] = stats();
	$roman = categoryId($categories, 'Román');
	foreach ([2022 => 8, 2023 => 9, 2024 => 12, 2025 => 7, 2026 => 6] as $year => $count) {
		addBooks($books, $year, $count, $roman);
	}
	addBooks($books, 2025, 2, $roman, unfinished: true);
	for ($i = 0; $i < 3; $i++) {
		$books->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Manual, "Přání $i", null, null, false, null));
	}
	addBooks($books, 2024, 4, $roman, profile: Profile::Anna);

	$s = $calculator->forProfile(Profile::Anton, null);
	Assert::same(42, $s->total);
	Assert::same(2022, $s->firstYear);
	Assert::same(9, $s->averagePerYear);
	Assert::same(2024, $s->bestYear);
	Assert::same([2022, 2023, 2024, 2025, 2026], array_map(fn($y) => $y->year, $s->years));
	Assert::same([8, 9, 12, 7, 6], array_map(fn($y) => $y->count, $s->years));
	Assert::true($s->years[4]->current);
	Assert::false($s->years[3]->current);
	Assert::same([2026, 2025, 2024, 2023, 2022], $s->availableYears);
	Assert::null($s->selectedYear);
	Assert::same('Román', $s->top[0]->name);
	Assert::same(42, $s->top[0]->count);
});

test('years with zero are filled and ties go to the later year', function (): void {
	[$calculator, $books] = stats();
	addBooks($books, 2023, 3);
	addBooks($books, 2026, 3);
	$s = $calculator->forProfile(Profile::Anton, null);
	Assert::same([3, 0, 0, 3], array_map(fn($y) => $y->count, $s->years));
	Assert::same(2026, $s->bestYear);
	Assert::same(1, $s->averagePerYear);
	Assert::same([2026, 2023], $s->availableYears);
});

test('average when only this year', function (): void {
	[$calculator, $books] = stats();
	addBooks($books, 2026, 5);
	Assert::same(5, $calculator->forProfile(Profile::Anton, null)->averagePerYear);
});

test('top five and rest', function (): void {
	[$calculator, $books, $categories] = stats();
	$names = ['Román' => 11, 'Fantasy' => 9, 'Zdraví' => 6, 'Komunikace' => 5, 'Produktivita' => 4, 'Společnost' => 3, 'Byznys a vedení' => 2];
	foreach ($names as $name => $count) {
		addBooks($books, 2025, $count, categoryId($categories, $name));
	}
	addBooks($books, 2025, 2);
	$s = $calculator->forProfile(Profile::Anton, null);
	Assert::same(42, $s->total);
	Assert::count(5, $s->top);
	Assert::same(['Román', 'Fantasy', 'Zdraví', 'Komunikace', 'Produktivita'], array_map(fn($c) => $c->name, $s->top));
	Assert::same([['Společnost', 3], ['Byznys a vedení', 2]], array_map(fn($c) => [$c->name, $c->count], $s->rest));
	Assert::same('romány', $s->top[0]->phrase);
});

test('equal counts sort by name', function (): void {
	[$calculator, $books, $categories] = stats();
	addBooks($books, 2025, 2, categoryId($categories, 'Zdraví'));
	addBooks($books, 2025, 2, categoryId($categories, 'Fantasy'));
	Assert::same(['Fantasy', 'Zdraví'], array_map(fn($c) => $c->name, $calculator->forProfile(Profile::Anton, null)->top));
});

test('year filter', function (): void {
	[$calculator, $books, $categories] = stats();
	addBooks($books, 2024, 5, categoryId($categories, 'Román'));
	addBooks($books, 2025, 3, categoryId($categories, 'Detektivka a thriller'));
	addBooks($books, 2025, 1, categoryId($categories, 'Román'));
	$s = $calculator->forProfile(Profile::Anton, 2025);
	Assert::same(9, $s->total);
	Assert::same(2025, $s->selectedYear);
	Assert::same([['Detektivka a thriller', 3], ['Román', 1]], array_map(fn($c) => [$c->name, $c->count], $s->top));
});

test('unknown year is ignored', function (): void {
	[$calculator, $books] = stats();
	addBooks($books, 2025, 2);
	Assert::null($calculator->forProfile(Profile::Anton, 1999)->selectedYear);
});

test('empty', function (): void {
	[$calculator] = stats();
	$s = $calculator->forProfile(Profile::Anna, null);
	Assert::same(0, $s->total);
	Assert::null($s->firstYear);
	Assert::null($s->bestYear);
	Assert::same([], $s->top);
	Assert::same([], $s->rest);
	Assert::same([], $s->years);
	Assert::same(0, $s->averagePerYear);
});
