<?php

declare(strict_types=1);

namespace App\Support;

final class Plural
{
	public static function books(int $count): string
	{
		return $count . ' ' . self::booksWord($count);
	}

	public static function booksWord(int $count): string
	{
		return match (true) {
			$count === 1 => 'kniha',
			$count >= 2 && $count <= 4 => 'knihy',
			default => 'knih',
		};
	}
}
