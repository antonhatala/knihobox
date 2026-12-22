<?php

declare(strict_types=1);

use App\Book\DatePrecision;
use App\Book\ReadDateInput;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

function today(string $at = '2026-12-22T12:00:00+01:00'): DateTimeImmutable
{
	return (new DateTimeImmutable($at))->setTimezone(new DateTimeZone('Europe/Prague'));
}

test('prague midnight', function (): void {
	$date = ReadDateInput::parse('day', '2026-12-31', null, null, today('2026-12-31T23:30:00+01:00'));
	Assert::same(2026, $date->year());
	Assert::same('2026-12-31', $date->toDb());
});

test('rejects future', function (): void {
	Assert::exception(
		static fn() => ReadDateInput::parse('day', '2027-01-01', null, null, today('2026-12-31T23:30:00+01:00')),
		InvalidArgumentException::class,
		'Datum nemůže být v budoucnu.',
	);
	Assert::exception(static fn() => ReadDateInput::parse('month', null, '2027-01', null, today()), InvalidArgumentException::class, 'Datum nemůže být v budoucnu.');
	Assert::exception(static fn() => ReadDateInput::parse('year', null, null, '2027', today()), InvalidArgumentException::class, 'Datum nemůže být v budoucnu.');
});

test('month and year', function (): void {
	$month = ReadDateInput::parse('month', null, '2026-12', null, today());
	Assert::same('2026-12-01', $month->toDb());
	Assert::same(DatePrecision::Month, $month->precision);
	$year = ReadDateInput::parse('year', null, null, '2024', today());
	Assert::same('2024-01-01', $year->toDb());
	Assert::same(DatePrecision::Year, $year->precision);
});

test('rejects malformed and too old', function (): void {
	foreach ([['day', '2026-02-30', null, null], ['day', '22.12.2026', null, null], ['month', null, '2026-13', null], ['year', null, null, '1949'], ['year', null, null, 'abc'], ['hour', null, null, null], ['day', null, null, null]] as [$p, $d, $m, $y]) {
		Assert::exception(static fn() => ReadDateInput::parse($p, $d, $m, $y, today()), InvalidArgumentException::class);
	}
});
