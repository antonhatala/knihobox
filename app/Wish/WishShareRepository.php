<?php

declare(strict_types=1);

namespace App\Wish;

use App\Database\Db;
use App\Profile\Profile;
use App\Support\Clock;

final class WishShareRepository
{
	public function __construct(
		private readonly Db $db,
		private readonly Clock $clock,
	) {
	}

	public function activeToken(Profile $profile): string
	{
		$token = $this->db->fetchField('SELECT token FROM wish_share WHERE profile = ? AND revoked_at IS NULL', [$profile->value]);

		return is_string($token) ? $token : $this->create($profile);
	}

	public function rotate(Profile $profile): string
	{
		return $this->db->transaction(function () use ($profile): string {
			$this->db->execute(
				'UPDATE wish_share SET revoked_at = ? WHERE profile = ? AND revoked_at IS NULL',
				[$this->clock->now()->format(DATE_ATOM), $profile->value],
			);

			return $this->create($profile);
		});
	}

	public function profileForToken(string $token): ?Profile
	{
		if (!ShareToken::isValid($token)) {
			return null;
		}

		$profile = $this->db->fetchField('SELECT profile FROM wish_share WHERE token = ? AND revoked_at IS NULL', [$token]);

		return is_string($profile) ? Profile::tryFrom($profile) : null;
	}

	private function create(Profile $profile): string
	{
		$token = ShareToken::generate();
		$this->db->execute(
			'INSERT INTO wish_share (profile, token, created_at) VALUES (?, ?, ?)',
			[$profile->value, $token, $this->clock->now()->format(DATE_ATOM)],
		);

		return $token;
	}
}
