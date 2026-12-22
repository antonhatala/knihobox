<?php

declare(strict_types=1);

namespace App\Cover;

final readonly class FoundCover
{
	public function __construct(
		public CoverOrigin $source,
		public string $url,
		public string $filePath,
		public ?string $volumeId,
		public ?string $isbn,
		public ?int $publishedYear,
	) {
	}
}
