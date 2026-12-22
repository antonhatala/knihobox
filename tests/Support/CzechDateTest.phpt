<?php

declare(strict_types=1);

use App\Book\DatePrecision;
use App\Book\ReadDate;
use App\Support\CzechDate;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$today = new DateTimeImmutable('2026-12-22T10:00:00+01:00');

test('timeline label for exact day', function () use ($today): void {
	Assert::same(['month' => 'LIS', 'day' => '12'], CzechDate::timelineLabel(ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12), $today));
	Assert::same(['month' => 'ČVC', 'day' => '14'], CzechDate::timelineLabel(ReadDate::fromParts(DatePrecision::Day, 2026, 7, 14), $today));
});

test('timeline label for today', function () use ($today): void {
	Assert::same(['month' => 'DNES', 'day' => null], CzechDate::timelineLabel(ReadDate::fromParts(DatePrecision::Day, 2026, 12, 22), $today));
});

test('timeline label for month and year', function () use ($today): void {
	Assert::same(['month' => 'ZÁŘ', 'day' => null], CzechDate::timelineLabel(ReadDate::fromParts(DatePrecision::Month, 2026, 9), $today));
	Assert::same(['month' => null, 'day' => null], CzechDate::timelineLabel(ReadDate::fromParts(DatePrecision::Year, 2026), $today));
});

test('all month abbreviations', function () use ($today): void {
	$labels = array_map(
		static fn(int $m): ?string => CzechDate::timelineLabel(ReadDate::fromParts(DatePrecision::Month, 2025, $m), $today)['month'],
		range(1, 12),
	);
	Assert::same(['LED', 'ÚNO', 'BŘE', 'DUB', 'KVĚ', 'ČVN', 'ČVC', 'SRP', 'ZÁŘ', 'ŘÍJ', 'LIS', 'PRO'], $labels);
});

test('long format', function (): void {
	Assert::same('12. listopadu 2026', CzechDate::long(ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12)));
	Assert::same('1. ledna 2026', CzechDate::long(ReadDate::fromParts(DatePrecision::Day, 2026, 1, 1)));
	Assert::same('Prosinec 2026', CzechDate::long(ReadDate::fromParts(DatePrecision::Month, 2026, 12)));
	Assert::same('2026', CzechDate::long(ReadDate::fromParts(DatePrecision::Year, 2026)));
});

test('form label says today', function () use ($today): void {
	Assert::same('Dnes, 22. prosince 2026', CzechDate::formLabel(ReadDate::fromParts(DatePrecision::Day, 2026, 12, 22), $today));
	Assert::same('21. prosince 2026', CzechDate::formLabel(ReadDate::fromParts(DatePrecision::Day, 2026, 12, 21), $today));
	Assert::same('Prosinec 2026', CzechDate::formLabel(ReadDate::fromParts(DatePrecision::Month, 2026, 12), $today));
});
