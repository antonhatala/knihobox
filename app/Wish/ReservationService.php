<?php

declare(strict_types=1);

namespace App\Wish;

use App\Database\Db;
use App\Database\Row;
use App\Support\Clock;

final class ReservationService
{
	public const int LifetimeSeconds = 30 * 24 * 3600;

	public function __construct(
		private readonly Db $db,
		private readonly Clock $clock,
	) {
	}

	public function state(int $bookId, ?string $visitorToken): ReservationState
	{
		return $this->states([$bookId], $visitorToken)[$bookId];
	}

	/**
	 * @param list<int> $bookIds
	 * @return array<int, ReservationState>
	 */
	public function states(array $bookIds, ?string $visitorToken): array
	{
		$states = array_fill_keys($bookIds, ReservationState::Free);
		if ($bookIds === []) {
			return $states;
		}

		$placeholders = implode(', ', array_fill(0, count($bookIds), '?'));
		$rows = $this->db->fetchAll(
			"SELECT book_id, visitor_hash FROM reservation WHERE book_id IN ({$placeholders}) AND created_at >= ?",
			[...$bookIds, $this->oldestValid()],
		);
		$mine = $visitorToken !== null ? self::hash($visitorToken) : null;
		foreach ($rows as $row) {
			$states[Row::int($row['book_id'])] = $row['visitor_hash'] === $mine ? ReservationState::Mine : ReservationState::Taken;
		}

		return $states;
	}

	public function reserve(int $bookId, string $visitorToken): bool
	{
		$hash = self::hash($visitorToken);

		return $this->db->transaction(function () use ($bookId, $hash): bool {
			$this->db->execute('DELETE FROM reservation WHERE book_id = ? AND created_at < ?', [$bookId, $this->oldestValid()]);
			$this->db->execute(
				'INSERT INTO reservation (book_id, visitor_hash, created_at) VALUES (?, ?, ?) ON CONFLICT (book_id) DO NOTHING',
				[$bookId, $hash, $this->clock->now()->getTimestamp()],
			);

			return $this->db->fetchField('SELECT visitor_hash FROM reservation WHERE book_id = ?', [$bookId]) === $hash;
		});
	}

	public function cancel(int $bookId, string $visitorToken): void
	{
		$this->db->execute('DELETE FROM reservation WHERE book_id = ? AND visitor_hash = ?', [$bookId, self::hash($visitorToken)]);
	}

	public function purgeExpired(): int
	{
		return $this->db->execute('DELETE FROM reservation WHERE created_at < ?', [$this->oldestValid()]);
	}

	private function oldestValid(): int
	{
		return $this->clock->now()->getTimestamp() - self::LifetimeSeconds;
	}

	private static function hash(string $visitorToken): string
	{
		return hash('sha256', $visitorToken);
	}
}
