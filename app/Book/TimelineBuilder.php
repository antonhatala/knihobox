<?php

declare(strict_types=1);

namespace App\Book;

final class TimelineBuilder
{
	/**
	 * @param list<Book> $books
	 * @return list<TimelineYear>
	 */
	public function build(array $books): array
	{
		$groups = [];
		foreach ($books as $book) {
			$year = $book->readDate?->year();
			if ($year === null) {
				continue;
			}

			$groups[$year][] = $book;
		}

		$years = [];
		foreach ($groups as $year => $group) {
			$finished = array_filter($group, static fn(Book $book): bool => !$book->unfinished);
			$years[] = new TimelineYear($year, count($finished), $group);
		}

		return $years;
	}
}
