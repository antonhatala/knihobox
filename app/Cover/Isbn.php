<?php

declare(strict_types=1);

namespace App\Cover;

final class Isbn
{
	public static function normalize(string $raw): ?string
	{
		$value = preg_split('/[\s(]/u', trim($raw))[0] ?? '';
		$value = strtoupper(str_replace(['-', "\u{2010}", "\u{2011}"], '', $value));

		if (preg_match('/^\d{9}[\dX]$/D', $value) === 1) {
			return self::validTen($value) ? self::withCheckDigit('978' . substr($value, 0, 9)) : null;
		}

		if (preg_match('/^97[89]\d{10}$/D', $value) === 1) {
			return self::withCheckDigit(substr($value, 0, 12)) === $value ? $value : null;
		}

		return null;
	}

	private static function validTen(string $value): bool
	{
		$sum = 0;
		for ($i = 0; $i < 10; $i++) {
			$digit = $value[$i] === 'X' ? 10 : (int) $value[$i];
			if ($digit === 10 && $i !== 9) {
				return false;
			}

			$sum += $digit * (10 - $i);
		}

		return $sum % 11 === 0;
	}

	private static function withCheckDigit(string $twelve): string
	{
		$sum = 0;
		for ($i = 0; $i < 12; $i++) {
			$sum += (int) $twelve[$i] * ($i % 2 === 0 ? 1 : 3);
		}

		return $twelve . (string) ((10 - $sum % 10) % 10);
	}
}
