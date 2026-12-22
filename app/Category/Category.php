<?php

declare(strict_types=1);

namespace App\Category;

final readonly class Category
{
	public function __construct(
		public int $id,
		public string $name,
		public string $slug,
		public string $color,
		public string $phrase,
		public bool $createdByAi,
	) {
	}
}
