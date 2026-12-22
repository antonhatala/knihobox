<?php

declare(strict_types=1);

namespace App\Cover;

use Nette\Utils\Strings;

final class Titles
{
	public static function main(string $title): string
	{
		$title = trim(explode(':', $title, 2)[0]);
		if (preg_match_all('/[.!?](?=\s|$)/u', $title, $matches, PREG_OFFSET_CAPTURE) > 0) {
			foreach ($matches[0] as [, $offset]) {
				$part = trim(substr($title, 0, $offset));
				if (count(preg_split('/\s+/u', $part) ?: []) >= 2) {
					return $part;
				}
			}
		}

		return $title;
	}

	public static function matches(string $catalogTitle, string $wanted): bool
	{
		$catalog = Strings::webalize(self::main($catalogTitle));
		$mine = Strings::webalize(self::main($wanted));
		if ($catalog === '') {
			return false;
		}

		return $catalog === $mine || (str_contains($catalog, '-') && str_starts_with($mine, $catalog . '-'));
	}
}
