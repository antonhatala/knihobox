<?php

declare(strict_types=1);

namespace App\Book;

use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;
use App\Profile\Profile;

final class BookCreator
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly JobQueue $queue,
	) {
	}

	public function addManual(Profile $profile, BookList $list, string $title, ?string $author, ?ReadDate $readDate, bool $unfinished): int
	{
		$id = $this->books->create(new NewBook($profile, $list, BookSource::Manual, $title, $author, $readDate, $unfinished, null));
		$this->queue->enqueue($id, JobKind::EnrichText);

		return $id;
	}

	public function addPhoto(Profile $profile, BookList $list, string $photoPath, ?ReadDate $readDate): int
	{
		$id = $this->books->create(new NewBook($profile, $list, BookSource::Photo, null, null, $readDate, false, $photoPath));
		$this->queue->enqueue($id, JobKind::RecognizePhoto);

		return $id;
	}
}
