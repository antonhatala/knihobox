<?php

declare(strict_types=1);

namespace App\Book;

final readonly class CoverChoice
{
	public function __construct(
		public CoverSource $source,
		public ?int $candidateId,
	) {
	}
}
