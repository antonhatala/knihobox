<?php

declare(strict_types=1);

namespace App\Wish;

use App\Database\Db;
use App\Database\Row;
use App\Support\Clock;

final class ReservationRateLimit
{
	private const int MaxPerHour = 20;

	public function __construct(
		private readonly Db $db,
		private readonly Clock $clock,
	) {
	}

	public static function clientIp(?string $forwardedFor, ?string $remoteAddress): string
	{
		$first = trim(explode(',', $forwardedFor ?? '')[0]);
		if ($first !== '') {
			return $first;
		}

		return $remoteAddress !== null && $remoteAddress !== '' ? $remoteAddress : 'unknown';
	}

	public function allow(string $ip): bool
	{
		$hash = hash('sha256', $ip);
		$now = $this->clock->now()->getTimestamp();
		$windowStart = $now - 3600;

		return $this->db->transaction(function () use ($hash, $now, $windowStart): bool {
			$this->db->execute('DELETE FROM reservation_attempt WHERE created_at < ?', [$windowStart]);
			$count = Row::int($this->db->fetchField('SELECT COUNT(*) FROM reservation_attempt WHERE ip_hash = ?', [$hash]));
			if ($count >= self::MaxPerHour) {
				return false;
			}

			$this->db->execute('INSERT INTO reservation_attempt (ip_hash, created_at) VALUES (?, ?)', [$hash, $now]);

			return true;
		});
	}
}
