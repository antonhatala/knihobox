<?php

declare(strict_types=1);

namespace App\Cover;

final readonly class Edition
{
	public function __construct(
		public string $isbn,
		public ?int $year,
	) {
	}
}
