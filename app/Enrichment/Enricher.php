<?php

declare(strict_types=1);

namespace App\Enrichment;

use App\Book\Book;
use App\Book\BookRepository;
use App\Book\BookUpdate;
use App\Book\CoverSource;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Cover\PhotoStorage;
use App\Support\Similarity;

final class Enricher
{
	private const int MaxCandidates = 8;

	public function __construct(
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly BookRecognizer $recognizer,
		private readonly BookCatalog $catalog,
		private readonly PhotoStorage $photos,
	) {
	}

	public function process(Job $job): void
	{
		$book = $this->books->get($job->bookId);
		$recognition = $this->recognize($job, $book);

		$category = $this->categories->findByName($recognition->category)
			?? $this->categories->create($recognition->category, $recognition->categoryPhrase);

		$title = $book->isLocked(LockableField::Title) ? (string) $book->title : ($recognition->title ?? (string) $book->title);
		$recognizedAuthors = $recognition->authors !== [] ? $recognition->authors : ($book->author !== null ? [$book->author] : []);
		$searchAuthor = $book->isLocked(LockableField::Author) ? $book->author : ($recognizedAuthors[0] ?? null);
		$hits = $this->catalog->search($title, $searchAuthor);
		$author = $this->resolveAuthor($recognizedAuthors, $hits[0] ?? null);

		$update = (new BookUpdate)->status(EnrichmentStatus::Done);
		if (!$book->isLocked(LockableField::Title)) {
			$update->title($title);
		}

		if (!$book->isLocked(LockableField::Author)) {
			$update->author($author);
		}

		if (!$book->isLocked(LockableField::Category)) {
			$update->category($category->id);
		}

		if (!$book->isLocked(LockableField::Cover)) {
			$saved = $this->covers->replace($book->id, $this->candidates($hits));
			match (true) {
				$saved !== [] => $update->cover(CoverSource::Candidate, $saved[0]->id),
				$book->photoPath !== null => $update->cover(CoverSource::Photo),
				default => $update->cover(CoverSource::None),
			};
		}

		$this->books->update($book->id, $update);
	}

	private function recognize(Job $job, Book $book): Recognition
	{
		$categories = $this->categories->all();
		if ($job->kind === JobKind::RecognizePhoto) {
			if ($book->photoPath === null) {
				throw new PermanentEnrichmentException('Kniha nemá fotku.');
			}

			return $this->recognizer->recognizePhoto($this->photos->absolutePath($book->photoPath), $categories);
		}

		if ($book->title === null || trim($book->title) === '') {
			throw new PermanentEnrichmentException('Kniha nemá název.');
		}

		return $this->recognizer->describe($book->title, $book->author, $categories);
	}

	/** @param list<string> $recognized */
	private function resolveAuthor(array $recognized, ?CatalogHit $hit): ?string
	{
		$catalogAuthor = $hit->authors[0] ?? null;
		if ($recognized === []) {
			return $hit !== null && $hit->authors !== [] ? implode(', ', $hit->authors) : null;
		}

		if ($catalogAuthor !== null && Similarity::sameName($recognized[0], $catalogAuthor)) {
			$recognized[0] = $catalogAuthor;
		}

		return implode(', ', $recognized);
	}

	/**
	 * @param list<CatalogHit> $hits
	 * @return list<array{url: string, volumeId: string, publishedYear: ?int}>
	 */
	private function candidates(array $hits): array
	{
		$items = [];
		foreach ($hits as $hit) {
			if ($hit->coverUrl === null || isset($items[$hit->coverUrl])) {
				continue;
			}

			$items[$hit->coverUrl] = ['url' => $hit->coverUrl, 'volumeId' => $hit->volumeId, 'publishedYear' => $hit->publishedYear];
			if (count($items) === self::MaxCandidates) {
				break;
			}
		}

		return array_values($items);
	}
}
