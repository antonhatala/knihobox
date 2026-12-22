<?php

declare(strict_types=1);

namespace App\Enrichment;

use App\Database\Db;
use App\Database\Row;
use App\Support\Clock;

final class JobQueue
{
	private const int LockSeconds = 300;

	public function __construct(
		private readonly Db $db,
		private readonly Clock $clock,
	) {
	}

	public function enqueue(int $bookId, JobKind $kind): void
	{
		$this->db->execute(
			'INSERT INTO job (book_id, kind, attempts, run_after, locked_until, last_error, created_at) VALUES (?, ?, 0, ?, NULL, NULL, ?)
			ON CONFLICT (book_id) DO UPDATE SET kind = excluded.kind, attempts = 0, run_after = excluded.run_after, locked_until = NULL, last_error = NULL',
			[$bookId, $kind->value, $this->now(), $this->clock->now()->format(DATE_ATOM)],
		);
	}

	public function claimNext(): ?Job
	{
		$now = $this->now();

		return $this->db->transaction(function () use ($now): ?Job {
			$row = $this->db->fetch(
				'SELECT * FROM job WHERE run_after <= ? AND (locked_until IS NULL OR locked_until <= ?) ORDER BY run_after, id LIMIT 1',
				[$now, $now],
			);
			if ($row === null) {
				return null;
			}

			$id = Row::int($row['id']);
			$lockedUntil = $now + self::LockSeconds;
			$this->db->execute('UPDATE job SET locked_until = ? WHERE id = ?', [$lockedUntil, $id]);

			return new Job(
				$id,
				Row::int($row['book_id']),
				JobKind::from(Row::string($row['kind'])),
				Row::int($row['attempts']),
				$lockedUntil,
			);
		});
	}

	public function isClaimed(Job $job): bool
	{
		return $this->db->fetchField('SELECT 1 FROM job WHERE id = ? AND locked_until = ?', [$job->id, $job->lockedUntil]) !== null;
	}

	public function complete(Job $job): bool
	{
		return $this->db->execute('DELETE FROM job WHERE id = ? AND locked_until = ?', [$job->id, $job->lockedUntil]) > 0;
	}

	public function retryLater(Job $job, string $error): bool
	{
		$attempts = $job->attempts + 1;
		if ($attempts >= RetryPolicy::MaxAttempts) {
			return !$this->complete($job);
		}

		$this->db->execute(
			'UPDATE job SET attempts = ?, run_after = ?, locked_until = NULL, last_error = ? WHERE id = ? AND locked_until = ?',
			[$attempts, $this->now() + RetryPolicy::delay($attempts), mb_substr($error, 0, 500), $job->id, $job->lockedUntil],
		);

		return true;
	}

	public function abandon(Job $job, string $error): bool
	{
		return $this->complete($job);
	}

	private function now(): int
	{
		return $this->clock->now()->getTimestamp();
	}
}
