<?php

declare(strict_types=1);

namespace App\Cover;

use Nette\Utils\Strings;

final class Titles
{
	public const int Exact = 3;

	public const int Shorter = 2;

	public const int Longer = 1;

	public const int Other = 0;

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

	public static function rank(string $catalogTitle, string $wanted): int
	{
		$catalog = Strings::webalize(self::main($catalogTitle));
		$mine = Strings::webalize(self::main($wanted));
		if ($catalog === '' || $mine === '') {
			return self::Other;
		}

		return match (true) {
			$catalog === $mine => self::Exact,
			str_contains($catalog, '-') && str_starts_with($mine, $catalog . '-') => self::Shorter,
			str_starts_with($catalog, $mine . '-') => self::Longer,
			default => self::Other,
		};
	}

	/**
	 * @template T
	 * @param list<T> $items
	 * @param \Closure(T): string $title
	 * @return list<T>
	 */
	public static function best(array $items, \Closure $title, string $wanted, int $minimum): array
	{
		$ranked = [];
		$top = self::Other - 1;
		foreach ($items as $item) {
			$rank = self::rank($title($item), $wanted);
			$ranked[] = [$rank, $item];
			$top = max($top, $rank);
		}

		if ($top < $minimum) {
			return [];
		}

		return array_values(array_map(static fn(array $pair): mixed => $pair[1], array_filter($ranked, static fn(array $pair): bool => $pair[0] === $top)));
	}
}
