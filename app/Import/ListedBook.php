<?php

declare(strict_types=1);

namespace App\Import;

final readonly class ListedBook
{
	public function __construct(
		public int $year,
		public int $position,
		public string $title,
		public ?string $author,
		public bool $unfinished,
	) {
	}
}
