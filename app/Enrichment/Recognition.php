<?php

declare(strict_types=1);

namespace App\Enrichment;

final readonly class Recognition
{
	/** @param list<string> $authors */
	public function __construct(
		public bool $readable,
		public ?string $title,
		public array $authors,
		public string $category,
		public string $categoryPhrase,
		public bool $newCategory,
	) {
	}
}
