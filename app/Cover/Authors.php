<?php

declare(strict_types=1);

namespace App\Cover;

use Nette\Utils\Strings;

final class Authors
{
	public static function surname(?string $author): ?string
	{
		$words = preg_split('/\s+/u', trim(explode(',', $author ?? '', 2)[0]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$last = trim((string) end($words), '.;');

		return $last === '' ? null : $last;
	}

	public static function withoutFeminineSuffix(string $surname): ?string
	{
		return mb_strlen($surname) > 4 && str_ends_with(mb_strtolower($surname), 'ová') ? mb_substr($surname, 0, -3) : null;
	}

	/** @param list<string> $authors */
	public static function resemble(array $authors, string $author): bool
	{
		$mine = self::key($author);
		if ($mine === '') {
			return false;
		}

		foreach ($authors as $other) {
			$theirs = self::key($other);
			if ($theirs !== '' && ($theirs === $mine || (strlen($theirs) >= 3 && strlen($mine) >= 3 && levenshtein($theirs, $mine) <= 1))) {
				return true;
			}
		}

		return false;
	}

	private static function key(string $author): string
	{
		$key = Strings::webalize(self::surname($author) ?? '');

		return strlen($key) > 5 && str_ends_with($key, 'ova') ? substr($key, 0, -3) : $key;
	}
}
