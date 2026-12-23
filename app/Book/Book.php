<?php

declare(strict_types=1);

namespace App\Book;

use App\Profile\Profile;

final readonly class Book
{
	/** @param list<LockableField> $lockedFields */
	public function __construct(
		public int $id,
		public Profile $profile,
		public BookList $list,
		public ?string $title,
		public ?string $author,
		public ?int $categoryId,
		public ?ReadDate $readDate,
		public bool $unfinished,
		public EnrichmentStatus $status,
		public BookSource $source,
		public ?string $photoPath,
		public CoverSource $coverSource,
		public ?int $coverCandidateId,
		public array $lockedFields,
		public ?string $note,
	) {
	}

	public function isLocked(LockableField $field): bool
	{
		return in_array($field, $this->lockedFields, true);
	}
}
