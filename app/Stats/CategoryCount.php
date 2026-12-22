<?php

declare(strict_types=1);

namespace App\Stats;

final readonly class CategoryCount
{
	public function __construct(
		public int $categoryId,
		public string $name,
		public string $color,
		public string $phrase,
		public int $count,
	) {
	}
}
