<?php

declare(strict_types=1);

namespace App\Enrichment;

final readonly class CatalogHit
{
	/**
	 * @param list<string> $authors
	 * @param list<string> $isbns
	 */
	public function __construct(
		public string $volumeId,
		public string $title,
		public array $authors,
		public ?int $publishedYear,
		public ?string $coverUrl,
		public array $isbns = [],
	) {
	}
}
