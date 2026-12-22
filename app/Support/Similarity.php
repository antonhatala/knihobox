<?php

declare(strict_types=1);

namespace App\Support;

use Nette\Utils\Strings;

final class Similarity
{
	public static function sameName(string $a, string $b): bool
	{
		$left = str_replace('-', '', Strings::webalize($a));
		$right = str_replace('-', '', Strings::webalize($b));
		if ($left === '' || $right === '') {
			return false;
		}

		$tolerance = max(2, (int) floor(max(strlen($left), strlen($right)) * 0.25));

		return levenshtein($left, $right) <= $tolerance;
	}
}
