<?php

declare(strict_types=1);

namespace App\Book;

final class BookUpdate
{
	/** @var array<string, scalar|null> */
	private array $columns = [];

	/** @var list<LockableField> */
	private array $locks = [];

	public static function create(): self
	{
		return new self;
	}

	public function title(?string $title): static
	{
		$this->columns['title'] = $title;

		return $this;
	}

	public function author(?string $author): static
	{
		$this->columns['author'] = $author;

		return $this;
	}

	public function category(?int $categoryId): static
	{
		$this->columns['category_id'] = $categoryId;

		return $this;
	}

	public function readDate(?ReadDate $readDate): static
	{
		$this->columns['read_on'] = $readDate?->toDb();
		$this->columns['read_precision'] = $readDate?->precision->value;

		return $this;
	}

	public function unfinished(bool $unfinished): static
	{
		$this->columns['unfinished'] = $unfinished ? 1 : 0;

		return $this;
	}

	public function note(?string $note): static
	{
		$this->columns['note'] = $note;

		return $this;
	}

	public function status(EnrichmentStatus $status): static
	{
		$this->columns['status'] = $status->value;

		return $this;
	}

	public function photo(?string $photoPath): static
	{
		$this->columns['photo_path'] = $photoPath;

		return $this;
	}

	public function cover(CoverSource $source, ?int $candidateId = null): static
	{
		$this->columns['cover_source'] = $source->value;
		$this->columns['cover_candidate_id'] = $source === CoverSource::Candidate ? $candidateId : null;

		return $this;
	}

	public function list(BookList $list): static
	{
		$this->columns['list'] = $list->value;

		return $this;
	}

	public function lock(LockableField ...$fields): static
	{
		foreach ($fields as $field) {
			if (!in_array($field, $this->locks, true)) {
				$this->locks[] = $field;
			}
		}

		return $this;
	}

	/** @return array<string, scalar|null> */
	public function columns(): array
	{
		return $this->columns;
	}

	/** @return list<LockableField> */
	public function locks(): array
	{
		return $this->locks;
	}
}
