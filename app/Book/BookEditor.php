<?php

declare(strict_types=1);

namespace App\Book;

use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;

final class BookEditor
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly JobQueue $queue,
	) {
	}

	public function apply(Book $book, BookEdit $edit): void
	{
		$update = new BookUpdate;
		$identityChanged = false;

		if ($edit->title !== $book->title) {
			$update->title($edit->title)->lock(LockableField::Title);
			$identityChanged = true;
		}

		if ($edit->author !== $book->author) {
			$update->author($edit->author)->lock(LockableField::Author);
			$identityChanged = true;
		}

		if ($edit->categoryId !== $book->categoryId) {
			$update->category($edit->categoryId)->lock(LockableField::Category);
		}

		if ($edit->cover !== null && ($edit->cover->source !== $book->coverSource || $edit->cover->candidateId !== $book->coverCandidateId)) {
			$update->cover($edit->cover->source, $edit->cover->candidateId)->lock(LockableField::Cover);
		}

		if ($edit->readDate?->toDb() !== $book->readDate?->toDb() || $edit->readDate?->precision !== $book->readDate?->precision) {
			$update->readDate($edit->readDate);
		}

		if ($edit->unfinished !== $book->unfinished) {
			$update->unfinished($edit->unfinished);
		}

		$requeue = $identityChanged || $book->status === EnrichmentStatus::Failed;
		if ($requeue) {
			$update->status(EnrichmentStatus::Pending);
		}

		if ($update->columns() !== [] || $update->locks() !== []) {
			$this->books->update($book->id, $update);
		}

		if ($requeue) {
			$this->queue->enqueue($book->id, JobKind::EnrichText);
		}
	}
}
