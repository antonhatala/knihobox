<?php

declare(strict_types=1);

namespace App\Book;

final readonly class BookSeen
{
	public function __construct(
		public ?string $title,
		public ?string $author,
		public ?int $categoryId,
		public ?CoverChoice $cover,
	) {
	}

	public static function of(Book $book): self
	{
		return new self($book->title, $book->author, $book->categoryId, CoverChoice::of($book));
	}
}
