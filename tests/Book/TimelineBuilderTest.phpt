<?php

declare(strict_types=1);

use App\Book\BookRepository;
use App\Book\DatePrecision;
use App\Book\ReadDate;
use App\Book\TimelineBuilder;
use App\Profile\Profile;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

test('groups by year and counts finished', function (): void {
	$books = new BookRepository(TestDatabase::create(), new FakeClock);
	Fixtures::readBook($books, 'Kniha A', date: ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12));
	Fixtures::readBook($books, 'Kniha B', date: ReadDate::fromParts(DatePrecision::Month, 2026, 9));
	Fixtures::readBook($books, 'Kniha C', date: ReadDate::fromParts(DatePrecision::Day, 2026, 10, 5), unfinished: true);
	Fixtures::readBook($books, 'Kniha D', date: ReadDate::fromParts(DatePrecision::Year, 2025));

	$years = (new TimelineBuilder)->build($books->timeline(Profile::Anton));

	Assert::same([[2026, 2], [2025, 1]], array_map(fn($y) => [$y->year, $y->count], $years));
	Assert::same(['Kniha A', 'Kniha C', 'Kniha B'], array_map(fn($b) => $b->title, $years[0]->books));
});

test('empty list gives no years', function (): void {
	Assert::same([], (new TimelineBuilder)->build([]));
});
