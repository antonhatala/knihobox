<?php

declare(strict_types=1);

namespace App\Cover;

use App\Database\Db;
use App\Database\Row;

final class CoverCandidateRepository
{
	public function __construct(
		private readonly Db $db,
	) {
	}

	/** @return list<CoverCandidate> */
	public function forBook(int $bookId): array
	{
		return array_map(
			self::hydrate(...),
			$this->db->fetchAll('SELECT * FROM cover_candidate WHERE book_id = ? ORDER BY position', [$bookId]),
		);
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, string>
	 */
	public function urlsByIds(array $ids): array
	{
		if ($ids === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($ids), '?'));
		$urls = [];
		foreach ($this->db->fetchAll("SELECT id, url FROM cover_candidate WHERE id IN ($placeholders)", $ids) as $row) {
			$urls[Row::int($row['id'])] = Row::string($row['url']);
		}

		return $urls;
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, string>
	 */
	public function filesByIds(array $ids): array
	{
		if ($ids === []) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($ids), '?'));
		$files = [];
		foreach ($this->db->fetchAll("SELECT id, file_path FROM cover_candidate WHERE id IN ($placeholders) AND file_path IS NOT NULL", $ids) as $row) {
			$files[Row::int($row['id'])] = Row::string($row['file_path']);
		}

		return $files;
	}

	public function find(int $id): ?CoverCandidate
	{
		$row = $this->db->fetch('SELECT * FROM cover_candidate WHERE id = ?', [$id]);

		return $row === null ? null : self::hydrate($row);
	}

	/**
	 * @param list<array{url: string, volumeId: ?string, publishedYear: ?int, source?: CoverOrigin, isbn?: ?string, filePath?: ?string}> $items
	 * @return list<CoverCandidate>
	 */
	public function replace(int $bookId, array $items): array
	{
		$this->db->transaction(function () use ($bookId, $items): void {
			$this->db->execute('DELETE FROM cover_candidate WHERE book_id = ?', [$bookId]);
			foreach ($items as $position => $item) {
				$this->db->execute(
					'INSERT INTO cover_candidate (book_id, url, volume_id, published_year, position, source, isbn, file_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
					[$bookId, $item['url'], $item['volumeId'], $item['publishedYear'], $position, ($item['source'] ?? CoverOrigin::Google)->value, $item['isbn'] ?? null, $item['filePath'] ?? null],
				);
			}
		});

		return $this->forBook($bookId);
	}

	/** @param array<string, mixed> $row */
	private static function hydrate(array $row): CoverCandidate
	{
		return new CoverCandidate(
			id: Row::int($row['id']),
			bookId: Row::int($row['book_id']),
			url: Row::string($row['url']),
			volumeId: Row::nullableString($row['volume_id']),
			publishedYear: Row::nullableInt($row['published_year']),
			position: Row::int($row['position']),
			source: CoverOrigin::tryFrom(Row::string($row['source'])) ?? CoverOrigin::Google,
			isbn: Row::nullableString($row['isbn']),
			filePath: Row::nullableString($row['file_path']),
		);
	}
}
