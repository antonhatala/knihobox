<?php

declare(strict_types=1);

namespace App\Import;

use App\Category\CategoryRepository;
use App\Enrichment\BookCatalog;
use App\Enrichment\BookRecognizer;
use App\Enrichment\CatalogResolution;
use App\Enrichment\PermanentEnrichmentException;
use App\Enrichment\RetryableEnrichmentException;

final class ImportPreparer
{
	public function __construct(
		private readonly BookRecognizer $recognizer,
		private readonly BookCatalog $catalog,
		private readonly CategoryRepository $categories,
	) {
	}

	/**
	 * @param list<ListedBook> $books
	 * @return list<ImportRow>
	 */
	public function prepare(array $books, ?callable $progress = null): array
	{
		$rows = [];
		foreach ($books as $book) {
			$row = $this->prepareOne($book);
			if ($progress !== null) {
				$progress($row);
			}

			$rows[] = $row;
		}

		return $rows;
	}

	public function prepareOne(ListedBook $book): ImportRow
	{
		try {
			$recognition = $this->recognizer->describe($book->title, $book->author, $this->categories->all());
		} catch (RetryableEnrichmentException | PermanentEnrichmentException $e) {
			return new ImportRow($book->year, $book->position, $book->title, $book->author, null, null, $book->unfinished, [], $book->title, $book->author, $e->getMessage());
		}

		$title = $recognition->title !== null && trim($recognition->title) !== '' ? $recognition->title : $book->title;
		$recognizedAuthors = $recognition->authors !== [] ? $recognition->authors : ($book->author !== null ? [$book->author] : []);
		try {
			$hits = $this->catalog->search($title, $recognizedAuthors[0] ?? null);
		} catch (RetryableEnrichmentException) {
			$hits = [];
		}

		return new ImportRow(
			$book->year,
			$book->position,
			$title,
			CatalogResolution::author($recognizedAuthors, $hits[0] ?? null),
			$recognition->category,
			$recognition->categoryPhrase,
			$book->unfinished,
			CatalogResolution::candidates($hits),
			$book->title,
			$book->author,
			null,
		);
	}
}
