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
use App\Database\Db;
use Tracy\ILogger;

final class Enricher
{
	public function __construct(
		private readonly Db $db,
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly BookRecognizer $recognizer,
		private readonly BookCatalog $catalog,
		private readonly PhotoStorage $photos,
		private readonly JobQueue $queue,
		private readonly ILogger $logger,
	) {
	}

	public function process(Job $job): void
	{
		$book = $this->books->get($job->bookId);
		$recognition = $this->recognize($job, $book);

		$title = $book->isLocked(LockableField::Title) ? (string) $book->title : ($recognition->title ?? (string) $book->title);
		$recognizedAuthors = $recognition->authors !== [] ? $recognition->authors : ($book->author !== null ? [$book->author] : []);
		$searchAuthor = $book->isLocked(LockableField::Author) ? $book->author : ($recognizedAuthors[0] ?? null);
		try {
			$hits = $this->catalog->search($title, $searchAuthor);
		} catch (RetryableEnrichmentException | PermanentEnrichmentException $e) {
			$this->logger->log(sprintf('Katalog pro knihu %d selhal: %s', $book->id, $e->getMessage()), ILogger::WARNING);
			$hits = [];
		}
		$author = CatalogResolution::author($recognizedAuthors, $hits[0] ?? null);

		$this->db->transaction(function () use ($job, $recognition, $title, $author, $hits): void {
			if (!$this->queue->isClaimed($job)) {
				return;
			}

			$book = $this->books->get($job->bookId);
			$update = (new BookUpdate)->status(EnrichmentStatus::Done);
			if (!$book->isLocked(LockableField::Title)) {
				$update->title($title);
			}

			if (!$book->isLocked(LockableField::Author)) {
				$update->author($author);
			}

			if (!$book->isLocked(LockableField::Category)) {
				$category = $this->categories->findByName($recognition->category)
					?? $this->categories->create($recognition->category, $recognition->categoryPhrase);
				$update->category($category->id);
			}

			if (!$book->isLocked(LockableField::Cover)) {
				$saved = $this->covers->replace($book->id, CatalogResolution::candidates($hits));
				match (true) {
					$saved !== [] => $update->cover(CoverSource::Candidate, $saved[0]->id),
					$book->photoPath !== null => $update->cover(CoverSource::Photo),
					default => $update->cover(CoverSource::None),
				};
			}

			$this->books->update($book->id, $update);
		});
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
}
