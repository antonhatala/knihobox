<?php

declare(strict_types=1);

namespace App\Book;

use App\Database\Db;
use App\Database\Row;
use App\Profile\Profile;
use App\Support\Clock;
use DateTimeImmutable;
use RuntimeException;

final class BookRepository
{
	private const string TimelineOrder = "substr(read_on, 1, 4) DESC, (read_precision = 'year') ASC, read_on DESC, id DESC";

	public function __construct(
		private readonly Db $db,
		private readonly Clock $clock,
	) {
	}

	public function create(NewBook $book): int
	{
		$now = $this->clock->now()->format(DATE_ATOM);
		$this->db->execute(
			'INSERT INTO book (profile, list, title, author, read_on, read_precision, unfinished, status, source, photo_path, cover_source, created_at, updated_at)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
			[
				$book->profile->value,
				$book->list->value,
				$book->title,
				$book->author,
				$book->readDate?->toDb(),
				$book->readDate?->precision->value,
				$book->unfinished ? 1 : 0,
				EnrichmentStatus::Pending->value,
				$book->source->value,
				$book->photoPath,
				$book->photoPath !== null ? CoverSource::Photo->value : CoverSource::None->value,
				$now,
				$now,
			],
		);

		return $this->db->lastInsertId();
	}

	public function find(int $id, Profile $profile): ?Book
	{
		$row = $this->db->fetch('SELECT * FROM book WHERE id = ? AND profile = ?', [$id, $profile->value]);

		return $row === null ? null : self::hydrate($row);
	}

	public function get(int $id): Book
	{
		$row = $this->db->fetch('SELECT * FROM book WHERE id = ?', [$id]);
		if ($row === null) {
			throw new RuntimeException("Kniha {$id} neexistuje.");
		}

		return self::hydrate($row);
	}

	public function update(int $id, BookUpdate $update): void
	{
		$columns = $update->columns();

		if ($update->locks() !== []) {
			$locked = $this->get($id)->lockedFields;
			foreach ($update->locks() as $field) {
				if (!in_array($field, $locked, true)) {
					$locked[] = $field;
				}
			}
			$columns['locked_fields'] = json_encode(array_map(static fn(LockableField $f): string => $f->value, $locked), JSON_THROW_ON_ERROR);
		}

		$columns['updated_at'] = $this->clock->now()->format(DATE_ATOM);
		$set = implode(', ', array_map(static fn(string $column): string => "{$column} = ?", array_keys($columns)));
		$this->db->execute("UPDATE book SET {$set} WHERE id = ?", [...array_values($columns), $id]);
	}

	public function delete(int $id, Profile $profile): ?Book
	{
		$book = $this->find($id, $profile);
		if ($book !== null) {
			$this->db->execute('DELETE FROM book WHERE id = ?', [$id]);
		}

		return $book;
	}

	public function moveToTimeline(int $id, Profile $profile, DateTimeImmutable $today): void
	{
		$this->db->transaction(function () use ($id, $profile, $today): void {
			$this->db->execute(
				"UPDATE book SET list = 'read', read_on = ?, read_precision = 'day', unfinished = 0, updated_at = ? WHERE id = ? AND profile = ? AND list = 'wish'",
				[$today->format('Y-m-d'), $this->clock->now()->format(DATE_ATOM), $id, $profile->value],
			);
			$this->db->execute(
				"DELETE FROM reservation WHERE book_id = ? AND EXISTS (SELECT 1 FROM book WHERE id = ? AND profile = ? AND list = 'read')",
				[$id, $id, $profile->value],
			);
		});
	}

	/** @return list<Book> */
	public function timeline(Profile $profile): array
	{
		return $this->fetchBooks(
			"SELECT * FROM book WHERE profile = ? AND list = 'read' ORDER BY " . self::TimelineOrder,
			[$profile->value],
		);
	}

	/** @return list<Book> */
	public function wishes(Profile $profile): array
	{
		return $this->fetchBooks("SELECT * FROM book WHERE profile = ? AND list = 'wish' ORDER BY id DESC", [$profile->value]);
	}

	/** @return list<int> */
	public function idsNeedingCovers(bool $all): array
	{
		$missing = $all ? '' : " AND (b.cover_source = 'none' OR (b.cover_source = 'candidate' AND c.file_path IS NULL))";
		$rows = $this->db->fetchAll(
			'SELECT b.id FROM book b LEFT JOIN cover_candidate c ON c.id = b.cover_candidate_id WHERE b.title IS NOT NULL' . $missing . ' ORDER BY b.id',
		);

		return array_map(static fn(array $row): int => Row::int($row['id']), $rows);
	}

	public function countFinished(Profile $profile): int
	{
		return Row::int($this->db->fetchField(
			"SELECT COUNT(*) FROM book WHERE profile = ? AND list = 'read' AND unfinished = 0",
			[$profile->value],
		));
	}

	public function lastFinished(Profile $profile): ?Book
	{
		$row = $this->db->fetch(
			"SELECT * FROM book WHERE profile = ? AND list = 'read' AND unfinished = 0 AND title IS NOT NULL ORDER BY " . self::TimelineOrder . ' LIMIT 1',
			[$profile->value],
		);

		return $row === null ? null : self::hydrate($row);
	}

	/**
	 * @param list<int> $ids
	 * @return list<int>
	 */
	public function pendingIds(Profile $profile, array $ids): array
	{
		if ($ids === []) {
			return [];
		}

		$marks = implode(', ', array_fill(0, count($ids), '?'));
		$rows = $this->db->fetchAll(
			"SELECT id FROM book WHERE profile = ? AND status = 'pending' AND id IN ({$marks}) ORDER BY id",
			[$profile->value, ...$ids],
		);

		return array_map(static fn(array $row): int => Row::int($row['id']), $rows);
	}

	/**
	 * @param list<scalar|null> $params
	 * @return list<Book>
	 */
	private function fetchBooks(string $sql, array $params): array
	{
		return array_map(self::hydrate(...), $this->db->fetchAll($sql, $params));
	}

	/** @param array<string, mixed> $row */
	private static function hydrate(array $row): Book
	{
		$readOn = $row['read_on'];
		$precision = $row['read_precision'];
		/** @var list<string> $locked */
		$locked = json_decode(Row::string($row['locked_fields']), true, flags: JSON_THROW_ON_ERROR);

		return new Book(
			id: Row::int($row['id']),
			profile: Profile::from(Row::string($row['profile'])),
			list: BookList::from(Row::string($row['list'])),
			title: Row::nullableString($row['title']),
			author: Row::nullableString($row['author']),
			categoryId: Row::nullableInt($row['category_id']),
			readDate: is_string($readOn) && is_string($precision) ? ReadDate::fromDb($readOn, $precision) : null,
			unfinished: Row::int($row['unfinished']) === 1,
			status: EnrichmentStatus::from(Row::string($row['status'])),
			source: BookSource::from(Row::string($row['source'])),
			photoPath: Row::nullableString($row['photo_path']),
			coverSource: CoverSource::from(Row::string($row['cover_source'])),
			coverCandidateId: Row::nullableInt($row['cover_candidate_id']),
			lockedFields: array_map(LockableField::from(...), $locked),
			note: Row::nullableString($row['note']),
		);
	}
}
