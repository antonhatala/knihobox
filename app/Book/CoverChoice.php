<?php

declare(strict_types=1);

namespace App\Book;

final readonly class CoverChoice
{
	public function __construct(
		public CoverSource $source,
		public ?int $candidateId,
	) {
	}

	public static function of(Book $book): ?self
	{
		return match ($book->coverSource) {
			CoverSource::Candidate => $book->coverCandidateId !== null ? new self(CoverSource::Candidate, $book->coverCandidateId) : null,
			CoverSource::Photo => $book->photoPath !== null ? new self(CoverSource::Photo, null) : null,
			CoverSource::None => null,
		};
	}

	public function equals(?self $other): bool
	{
		return $other !== null && $other->source === $this->source && $other->candidateId === $this->candidateId;
	}
}
