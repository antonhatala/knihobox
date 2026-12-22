<?php

declare(strict_types=1);

namespace App\Cover;

final readonly class CoverCandidate
{
	public function __construct(
		public int $id,
		public int $bookId,
		public string $url,
		public ?string $volumeId,
		public ?int $publishedYear,
		public int $position,
		public CoverOrigin $source = CoverOrigin::Google,
		public ?string $isbn = null,
		public ?string $filePath = null,
	) {
	}
}
