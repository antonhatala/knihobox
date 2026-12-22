<?php

declare(strict_types=1);

namespace App\Cover;

use App\Book\Book;
use App\Book\BookRepository;
use App\Book\BookUpdate;
use App\Book\CoverSource;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Database\Db;
use App\Enrichment\Job;
use App\Enrichment\JobQueue;

final class CoverRefresher
{
	public function __construct(
		private readonly Db $db,
		private readonly BookRepository $books,
		private readonly CoverCandidateRepository $covers,
		private readonly CoverFinder $finder,
		private readonly JobQueue $queue,
	) {
	}

	public function refresh(int $bookId, ?Job $job = null): ?CoverOrigin
	{
		$book = $this->books->get($bookId);
		$found = $book->title !== null
			? $this->finder->find($bookId, $book->title, $book->author, $this->covers->forBook($bookId))
			: [];

		return $this->db->transaction(function () use ($bookId, $job, $found): ?CoverOrigin {
			if ($job !== null && !$this->queue->isClaimed($job)) {
				return null;
			}

			$book = $this->books->get($bookId);
			$previous = $book->coverCandidateId !== null ? $this->covers->find($book->coverCandidateId) : null;
			$saved = $this->covers->replace($bookId, array_map(static fn(FoundCover $cover): array => [
				'url' => $cover->url,
				'volumeId' => $cover->volumeId,
				'publishedYear' => $cover->publishedYear,
				'source' => $cover->source,
				'isbn' => $cover->isbn,
				'filePath' => $cover->filePath,
			], $found));

			$update = new BookUpdate;
			$chosen = self::choose($book, $previous, $saved);
			if ($chosen !== null) {
				$update->cover(CoverSource::Candidate, $chosen->id);
			} elseif (!self::keepsPhoto($book)) {
				$update->cover($book->photoPath !== null ? CoverSource::Photo : CoverSource::None);
			}

			if ($book->status === EnrichmentStatus::Pending) {
				$update->status(EnrichmentStatus::Done);
			}

			$this->books->update($bookId, $update);

			return $chosen?->source;
		});
	}

	/** @param list<CoverCandidate> $saved */
	private static function choose(Book $book, ?CoverCandidate $previous, array $saved): ?CoverCandidate
	{
		if (self::keepsPhoto($book)) {
			return null;
		}

		if ($book->isLocked(LockableField::Cover) && $book->coverSource === CoverSource::Candidate && $previous !== null) {
			foreach ($saved as $candidate) {
				if (($previous->volumeId !== null && $candidate->volumeId === $previous->volumeId) || $candidate->url === $previous->url) {
					return $candidate;
				}
			}
		}

		return $saved[0] ?? null;
	}

	private static function keepsPhoto(Book $book): bool
	{
		return $book->isLocked(LockableField::Cover) && $book->coverSource === CoverSource::Photo && $book->photoPath !== null;
	}
}
