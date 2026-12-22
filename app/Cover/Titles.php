<?php

declare(strict_types=1);

namespace App\Cover;

use Nette\Utils\Strings;

final class Titles
{
	public static function same(string $a, string $b): bool
	{
		$left = self::fold($a);

		return $left !== '' && $left === self::fold($b);
	}

	public static function beforeColon(string $title): string
	{
		return trim(explode(':', $title, 2)[0]);
	}

	private static function fold(string $title): string
	{
		return Strings::webalize(self::beforeColon($title));
	}
}
