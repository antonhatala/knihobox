<?php

declare(strict_types=1);

namespace App\Support;

use App\Book\DatePrecision;
use App\Book\ReadDate;
use DateTimeImmutable;

final class CzechDate
{
	private const array Abbreviations = [1 => 'LED', 'ÚNO', 'BŘE', 'DUB', 'KVĚ', 'ČVN', 'ČVC', 'SRP', 'ZÁŘ', 'ŘÍJ', 'LIS', 'PRO'];

	private const array Nominative = [1 => 'leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];

	private const array Genitive = [1 => 'ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];

	/** @return array{month: ?string, day: ?string} */
	public static function timelineLabel(ReadDate $date, DateTimeImmutable $today): array
	{
		return match ($date->precision) {
			DatePrecision::Year => ['month' => null, 'day' => null],
			DatePrecision::Month => ['month' => self::Abbreviations[$date->month()], 'day' => null],
			DatePrecision::Day => self::isToday($date, $today)
				? ['month' => 'DNES', 'day' => null]
				: ['month' => self::Abbreviations[$date->month()], 'day' => (string) $date->day()],
		};
	}

	public static function long(ReadDate $date): string
	{
		return match ($date->precision) {
			DatePrecision::Year => (string) $date->year(),
			DatePrecision::Month => mb_ucfirst(self::Nominative[$date->month()]) . ' ' . $date->year(),
			DatePrecision::Day => $date->day() . '. ' . self::Genitive[$date->month()] . ' ' . $date->year(),
		};
	}

	public static function formLabel(ReadDate $date, DateTimeImmutable $today): string
	{
		$long = self::long($date);

		return $date->precision === DatePrecision::Day && self::isToday($date, $today) ? 'Dnes, ' . $long : $long;
	}

	private static function isToday(ReadDate $date, DateTimeImmutable $today): bool
	{
		return $date->toDb() === $today->format('Y-m-d');
	}
}
