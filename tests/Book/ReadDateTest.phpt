<?php

declare(strict_types=1);

use App\Book\DatePrecision;
use App\Book\ReadDate;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('month precision normalizes to first day', function (): void {
	Assert::same('2026-11-01', ReadDate::fromParts(DatePrecision::Month, 2026, 11)->toDb());
});

test('year precision normalizes to first of january', function (): void {
	Assert::same('2024-01-01', ReadDate::fromParts(DatePrecision::Year, 2024)->toDb());
});

test('day precision keeps the day', function (): void {
	$date = ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12);
	Assert::same('2026-11-12', $date->toDb());
	Assert::same(2026, $date->year());
});

test('invalid day is rejected', function (): void {
	Assert::exception(static fn() => ReadDate::fromParts(DatePrecision::Day, 2026, 2, 30), InvalidArgumentException::class);
	Assert::exception(static fn() => ReadDate::fromParts(DatePrecision::Month, 2026, 13), InvalidArgumentException::class);
	Assert::exception(static fn() => ReadDate::fromParts(DatePrecision::Day, 2026, 2), InvalidArgumentException::class);
});

test('round trip through database values', function (): void {
	$date = ReadDate::fromDb('2026-11-01', 'month');
	Assert::same(DatePrecision::Month, $date->precision);
	Assert::same('2026-11-01', $date->toDb());
});
