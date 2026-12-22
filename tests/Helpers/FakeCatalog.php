<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Enrichment\BookCatalog;
use App\Enrichment\CatalogHit;

final class FakeCatalog implements BookCatalog
{
	/** @var list<array{string, string|null}> */
	public array $searches = [];

	/** @var list<string> */
	public array $largeCoverRequests = [];

	/**
	 * @param list<CatalogHit>|\Throwable $hits
	 * @param array<string, string> $largeCovers
	 * @param array<string, list<CatalogHit>> $byQuery
	 */
	public function __construct(
		private readonly array|\Throwable $hits = [],
		private readonly array $largeCovers = [],
		private readonly array $byQuery = [],
	) {
	}

	public function largeCover(string $volumeId): ?string
	{
		$this->largeCoverRequests[] = $volumeId;

		return $this->largeCovers[$volumeId] ?? null;
	}

	public function search(string $title, ?string $author): array
	{
		$this->searches[] = [$title, $author];
		$key = $title . '|' . ($author ?? '');
		if (isset($this->byQuery[$key])) {
			return $this->byQuery[$key];
		}

		if ($this->hits instanceof \Throwable) {
			throw $this->hits;
		}

		return $this->hits;
	}
}
