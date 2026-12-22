<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\DatePrecision;
use App\Book\NewBook;
use App\Book\ReadDate;
use App\Profile\Profile;

final class Fixtures
{
	public static function readBook(
		BookRepository $books,
		string $title = 'Saturnin',
		?string $author = 'Zdeněk Jirotka',
		Profile $profile = Profile::Anton,
		?ReadDate $date = null,
		bool $unfinished = false,
		?string $photo = null,
	): int {
		return $books->create(new NewBook(
			$profile,
			BookList::Read,
			$photo !== null ? BookSource::Photo : BookSource::Manual,
			$title,
			$author,
			$date ?? ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12),
			$unfinished,
			$photo,
		));
	}
}
