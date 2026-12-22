<?php

declare(strict_types=1);

namespace App\Enrichment;

use App\Support\Similarity;

final class CatalogResolution
{
	private const int MaxCandidates = 8;

	/** @param list<string> $recognized */
	public static function author(array $recognized, ?CatalogHit $hit): ?string
	{
		$catalogAuthor = $hit->authors[0] ?? null;
		if ($recognized === []) {
			return $hit !== null && $hit->authors !== [] ? implode(', ', $hit->authors) : null;
		}

		if ($catalogAuthor !== null && Similarity::sameName($recognized[0], $catalogAuthor)) {
			$recognized[0] = $catalogAuthor;
		}

		return implode(', ', $recognized);
	}

	/**
	 * @param list<CatalogHit> $hits
	 * @return list<array{url: string, volumeId: string, publishedYear: ?int}>
	 */
	public static function candidates(array $hits): array
	{
		$items = [];
		foreach ($hits as $hit) {
			if ($hit->coverUrl === null || isset($items[$hit->coverUrl])) {
				continue;
			}

			$items[$hit->coverUrl] = ['url' => $hit->coverUrl, 'volumeId' => $hit->volumeId, 'publishedYear' => $hit->publishedYear];
			if (count($items) === self::MaxCandidates) {
				break;
			}
		}

		return array_values($items);
	}
}
