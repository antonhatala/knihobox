<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Enrichment\BookCatalog;
use App\Enrichment\CatalogHit;

final class FakeCatalog implements BookCatalog
{
	/** @var list<array{string, string|null}> */
	public array $searches = [];

	/** @param list<CatalogHit>|\Throwable $hits */
	public function __construct(
		private readonly array|\Throwable $hits = [],
	) {
	}

	public function search(string $title, ?string $author): array
	{
		$this->searches[] = [$title, $author];
		if ($this->hits instanceof \Throwable) {
			throw $this->hits;
		}

		return $this->hits;
	}
}
