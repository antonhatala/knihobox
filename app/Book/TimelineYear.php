<?php

declare(strict_types=1);

namespace App\Book;

final readonly class TimelineYear
{
	/** @param list<Book> $books */
	public function __construct(
		public int $year,
		public int $count,
		public array $books,
	) {
	}
}
