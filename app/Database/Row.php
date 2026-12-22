<?php

declare(strict_types=1);

namespace App\Database;

use RuntimeException;

final class Row
{
	public static function int(mixed $value): int
	{
		return is_numeric($value) ? (int) $value : throw new RuntimeException('Očekávám číslo.');
	}

	public static function nullableInt(mixed $value): ?int
	{
		return $value === null ? null : self::int($value);
	}

	public static function string(mixed $value): string
	{
		return is_string($value) ? $value : throw new RuntimeException('Očekávám text.');
	}

	public static function nullableString(mixed $value): ?string
	{
		return $value === null ? null : self::string($value);
	}
}
