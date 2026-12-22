<?php

declare(strict_types=1);

namespace App\Book;

use App\Profile\Profile;

final readonly class NewBook
{
	public function __construct(
		public Profile $profile,
		public BookList $list,
		public BookSource $source,
		public ?string $title,
		public ?string $author,
		public ?ReadDate $readDate,
		public bool $unfinished,
		public ?string $photoPath,
	) {
	}
}
