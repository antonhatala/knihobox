<?php

declare(strict_types=1);

namespace App\Book;

final readonly class BookEdit
{
	public function __construct(
		public string $title,
		public ?string $author,
		public ?int $categoryId,
		public ?ReadDate $readDate,
		public bool $unfinished,
		public ?CoverChoice $cover,
		public ?BookSeen $seen = null,
	) {
	}
}
