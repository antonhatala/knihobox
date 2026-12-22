<?php

declare(strict_types=1);

namespace App\Book;

use App\Cover\CoverCandidateRepository;
use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;

final class BookEditor
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly JobQueue $queue,
		private readonly CoverCandidateRepository $covers,
	) {
	}

	public function apply(Book $book, BookEdit $edit): void
	{
		$seen = $edit->seen ?? BookSeen::of($book);
		$cover = $edit->cover !== null && !$edit->cover->equals($seen->cover) ? $edit->cover : null;
		if ($cover !== null) {
			$this->assertCoverBelongs($book, $cover);
		}

		$update = new BookUpdate;
		$identityChanged = false;

		if ($edit->title !== $seen->title) {
			$update->title($edit->title)->lock(LockableField::Title);
			$identityChanged = true;
		}

		if ($edit->author !== $seen->author) {
			$update->author($edit->author)->lock(LockableField::Author);
			$identityChanged = true;
		}

		if ($edit->categoryId !== $seen->categoryId) {
			$update->category($edit->categoryId)->lock(LockableField::Category);
		}

		if ($cover !== null) {
			$update->cover($cover->source, $cover->candidateId)->lock(LockableField::Cover);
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

	private function assertCoverBelongs(Book $book, CoverChoice $choice): void
	{
		$valid = match ($choice->source) {
			CoverSource::Candidate => $choice->candidateId !== null && $this->covers->find($choice->candidateId)?->bookId === $book->id,
			CoverSource::Photo => $book->photoPath !== null && $choice->candidateId === null,
			CoverSource::None => $choice->candidateId === null,
		};

		if (!$valid) {
			throw new \InvalidArgumentException('Neplatná obálka.');
		}
	}
}
