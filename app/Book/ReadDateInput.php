<?php

declare(strict_types=1);

namespace App\Book;

use DateTimeImmutable;
use InvalidArgumentException;

final class ReadDateInput
{
	public const int MinYear = 1950;

	public static function parse(string $precision, ?string $day, ?string $month, ?string $year, DateTimeImmutable $today): ReadDate
	{
		$date = match ($precision) {
			'day' => self::parseDay($day),
			'month' => self::parseMonth($month),
			'year' => self::parseYear($year),
			default => throw new InvalidArgumentException('Neplatné datum.'),
		};

		if ($date->year() < self::MinYear) {
			throw new InvalidArgumentException('Neplatné datum.');
		}

		$limit = match ($date->precision) {
			DatePrecision::Day => $today->format('Y-m-d'),
			DatePrecision::Month => $today->format('Y-m') . '-01',
			DatePrecision::Year => $today->format('Y') . '-01-01',
		};
		if ($date->toDb() > $limit) {
			throw new InvalidArgumentException('Datum nemůže být v budoucnu.');
		}

		return $date;
	}

	private static function parseDay(?string $value): ReadDate
	{
		if ($value === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) !== 1) {
			throw new InvalidArgumentException('Neplatné datum.');
		}

		return ReadDate::fromParts(DatePrecision::Day, (int) $m[1], (int) $m[2], (int) $m[3]);
	}

	private static function parseMonth(?string $value): ReadDate
	{
		if ($value === null || preg_match('/^(\d{4})-(\d{2})$/D', $value, $m) !== 1) {
			throw new InvalidArgumentException('Neplatné datum.');
		}

		return ReadDate::fromParts(DatePrecision::Month, (int) $m[1], (int) $m[2]);
	}

	private static function parseYear(?string $value): ReadDate
	{
		if ($value === null || preg_match('/^\d{4}$/D', $value) !== 1) {
			throw new InvalidArgumentException('Neplatné datum.');
		}

		return ReadDate::fromParts(DatePrecision::Year, (int) $value);
	}
}
