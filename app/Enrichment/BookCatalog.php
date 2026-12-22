<?php

declare(strict_types=1);

namespace App\Enrichment;

interface BookCatalog
{
	/** @return list<CatalogHit> */
	public function search(string $title, ?string $author): array;

	public function largeCover(string $volumeId): ?string;
}
