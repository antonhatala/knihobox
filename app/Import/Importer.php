<?php

declare(strict_types=1);

namespace App\Import;

use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\BookUpdate;
use App\Book\CoverSource;
use App\Book\DatePrecision;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Book\NewBook;
use App\Book\ReadDate;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Database\Db;
use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;
use App\Profile\Profile;
use App\Support\Clock;
use InvalidArgumentException;
use JsonException;

final class Importer
{
	private const int FirstYear = 1900;

	public function __construct(
		private readonly Db $db,
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly Clock $clock,
		private readonly JobQueue $queue,
	) {
	}

	public function import(Profile $profile, string $json): int
	{
		$rows = $this->parse($profile, $json);

		return $this->db->transaction(function () use ($profile, $rows): int {
			if ($this->wasImported($profile)) {
				throw new ImportException('Import už proběhl.');
			}

			foreach ($rows as $row) {
				$this->importRow($profile, $row);
			}

			$this->db->execute(
				'INSERT INTO import_run (profile, imported_at, count) VALUES (?, ?, ?)',
				[$profile->value, $this->clock->now()->format(DATE_ATOM), count($rows)],
			);

			return count($rows);
		});
	}

	public function wasImported(Profile $profile): bool
	{
		return $this->db->fetchField('SELECT 1 FROM import_run WHERE profile = ?', [$profile->value]) !== null;
	}

	/** @return list<ImportRow> */
	private function parse(Profile $profile, string $json): array
	{
		try {
			$file = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
			if (!is_array($file) || array_is_list($file) || !is_string($file['profile'] ?? null)) {
				throw new InvalidArgumentException('Import nemá profil.');
			}

			$data = $file['books'] ?? null;
			if (!is_array($data) || !array_is_list($data) || $data === []) {
				throw new InvalidArgumentException('Import musí být neprázdný seznam.');
			}

			$lastYear = (int) $this->clock->now()->format('Y');
			$rows = [];
			foreach ($data as $item) {
				if (!is_array($item)) {
					throw new InvalidArgumentException('Položka importu není objekt.');
				}

				$row = ImportRow::fromArray($item);
				if ($row->year < self::FirstYear || $row->year > $lastYear || $row->position < 1) {
					throw new InvalidArgumentException('Neplatný rok nebo pořadí.');
				}

				foreach ($row->covers as $cover) {
					if (!str_starts_with($cover['url'], 'https://') || filter_var($cover['url'], FILTER_VALIDATE_URL) === false) {
						throw new InvalidArgumentException('Neplatná adresa obálky.');
					}
				}

				$rows[] = $row;
			}
		} catch (JsonException | InvalidArgumentException) {
			throw new ImportException('Soubor nejde načíst.');
		}

		if ($file['profile'] !== $profile->value) {
			throw new ImportException('Soubor patří jinému profilu.');
		}

		usort($rows, static fn(ImportRow $a, ImportRow $b): int => [$a->year, $a->position] <=> [$b->year, $b->position]);

		return $rows;
	}

	private function importRow(Profile $profile, ImportRow $row): void
	{
		$id = $this->books->create(new NewBook(
			$profile,
			BookList::Read,
			BookSource::Import,
			$row->title,
			$row->author,
			ReadDate::fromParts(DatePrecision::Year, $row->year),
			$row->unfinished,
			null,
		));

		$update = BookUpdate::create()
			->status(EnrichmentStatus::Done)
			->lock(LockableField::Title, LockableField::Author, LockableField::Category, LockableField::Cover);

		if ($row->category !== null) {
			$category = $this->categories->findByName($row->category)
				?? $this->categories->create($row->category, $row->categoryPhrase ?? mb_strtolower($row->category));
			$update->category($category->id);
		}

		$candidates = $row->covers !== [] ? $this->covers->replace($id, $row->covers) : [];
		$update->cover($candidates !== [] ? CoverSource::Candidate : CoverSource::None, $candidates[0]->id ?? null);
		$this->books->update($id, $update);
		$this->queue->enqueue($id, JobKind::FindCovers);
	}
}
