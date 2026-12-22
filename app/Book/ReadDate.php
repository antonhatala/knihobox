<?php

declare(strict_types=1);

namespace App\Book;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class ReadDate
{
	public function __construct(
		public DateTimeImmutable $date,
		public DatePrecision $precision,
	) {
	}

	public static function fromParts(DatePrecision $precision, int $year, ?int $month = null, ?int $day = null): self
	{
		[$month, $day] = match ($precision) {
			DatePrecision::Year => [1, 1],
			DatePrecision::Month => [$month ?? 0, 1],
			DatePrecision::Day => [$month ?? 0, $day ?? 0],
		};

		if (!checkdate($month, $day, $year)) {
			throw new InvalidArgumentException('Neplatné datum.');
		}

		$date = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), new DateTimeZone('Europe/Prague'));

		return new self($date, $precision);
	}

	public static function fromDb(string $readOn, string $precision): self
	{
		$parts = array_map('intval', explode('-', $readOn));

		return self::fromParts(DatePrecision::from($precision), $parts[0], $parts[1] ?? null, $parts[2] ?? null);
	}

	public function year(): int
	{
		return (int) $this->date->format('Y');
	}

	public function month(): int
	{
		return (int) $this->date->format('n');
	}

	public function day(): int
	{
		return (int) $this->date->format('j');
	}

	public function toDb(): string
	{
		return $this->date->format('Y-m-d');
	}
}
