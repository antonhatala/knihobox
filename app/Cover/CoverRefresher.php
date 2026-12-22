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
		private readonly CoverFiles $files,
	) {
	}

	public function refresh(int $bookId, ?Job $job = null): ?CoverOrigin
	{
		$book = $this->books->get($bookId);
		$carried = array_values(array_filter(
			$this->covers->forBook($bookId),
			static fn(CoverCandidate $candidate): bool => self::isLockedChoice($book, $candidate)
				|| ($candidate->filePath === null && $book->status !== EnrichmentStatus::Pending),
		));
		$found = $book->title !== null
			? $this->finder->find($bookId, $book->title, $book->author, $carried)
			: [];
		$complete = $book->title === null || $this->finder->complete();

		return $this->db->transaction(function () use ($bookId, $job, $found, $complete): ?CoverOrigin {
			if ($job !== null && !$this->queue->isClaimed($job)) {
				return null;
			}

			$book = $this->books->get($bookId);
			$previous = $book->coverCandidateId !== null ? $this->covers->find($book->coverCandidateId) : null;
			$stored = array_values(array_filter($this->covers->forBook($bookId), static fn(CoverCandidate $candidate): bool => $candidate->filePath !== null));
			$usable = array_values(array_filter($stored, fn(CoverCandidate $candidate): bool => !$this->files->isPlaceholder((string) $candidate->filePath)));
			$keepStored = !$complete;
			$kept = array_filter($usable, static fn(CoverCandidate $candidate): bool => $keepStored || self::isLockedChoice($book, $candidate));
			if ($found === [] && $book->status !== EnrichmentStatus::Pending && count($kept) === count($stored)) {
				return $book->coverSource === CoverSource::Candidate ? $previous?->source : null;
			}

			$items = array_map(static fn(FoundCover $cover): array => [
				'url' => $cover->url,
				'volumeId' => $cover->volumeId,
				'publishedYear' => $cover->publishedYear,
				'source' => $cover->source,
				'isbn' => $cover->isbn,
				'filePath' => $cover->filePath,
			], $found);
			foreach ($usable as $candidate) {
				$lockedChoice = self::isLockedChoice($book, $candidate);
				if (($lockedChoice || $keepStored) && self::matching($candidate, $found) === null) {
					$item = self::item($candidate);
					$lockedChoice ? array_unshift($items, $item) : $items[] = $item;
				}
			}

			$saved = $this->covers->replace($bookId, array_slice($items, 0, CoverFinder::MaxCovers));
			$update = new BookUpdate;
			$chosen = self::choose($book, $previous, $saved, $keepStored);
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

	/** @return array{url: string, volumeId: ?string, publishedYear: ?int, source: CoverOrigin, isbn: ?string, filePath: ?string} */
	private static function item(CoverCandidate $candidate): array
	{
		return [
			'url' => $candidate->url,
			'volumeId' => $candidate->volumeId,
			'publishedYear' => $candidate->publishedYear,
			'source' => $candidate->source,
			'isbn' => $candidate->isbn,
			'filePath' => $candidate->filePath,
		];
	}

	/** @param list<CoverCandidate> $saved */
	private static function choose(Book $book, ?CoverCandidate $previous, array $saved, bool $keepPrevious): ?CoverCandidate
	{
		if (self::keepsPhoto($book)) {
			return null;
		}

		if ($previous !== null && ($keepPrevious || self::isLockedChoice($book, $previous))) {
			$same = self::matching($previous, $saved);
			if ($same !== null) {
				return $same;
			}
		}

		return $saved[0] ?? null;
	}

	/**
	 * @template T of CoverCandidate|FoundCover
	 * @param list<T> $covers
	 * @return T|null
	 */
	private static function matching(CoverCandidate $previous, array $covers): CoverCandidate|FoundCover|null
	{
		foreach ($covers as $cover) {
			if (($previous->volumeId !== null && $cover->volumeId === $previous->volumeId)
				|| $cover->url === $previous->url
				|| ($previous->filePath !== null && $cover->filePath === $previous->filePath)) {
				return $cover;
			}
		}

		return null;
	}

	private static function isLockedChoice(Book $book, CoverCandidate $candidate): bool
	{
		return $book->isLocked(LockableField::Cover) && $book->coverSource === CoverSource::Candidate && $book->coverCandidateId === $candidate->id;
	}

	private static function keepsPhoto(Book $book): bool
	{
		return $book->isLocked(LockableField::Cover) && $book->coverSource === CoverSource::Photo && $book->photoPath !== null;
	}
}
