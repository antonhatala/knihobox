<?php

declare(strict_types=1);

namespace App\Wish;

final class ShareToken
{
	private const string Alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

	private const int Length = 16;

	public static function generate(): string
	{
		$token = '';
		for ($i = 0; $i < self::Length; $i++) {
			$token .= self::Alphabet[random_int(0, strlen(self::Alphabet) - 1)];
		}

		return $token;
	}

	public static function isValid(string $token): bool
	{
		return preg_match('/^[0-9A-Za-z]{16}$/D', $token) === 1;
	}
}
