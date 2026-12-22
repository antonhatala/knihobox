<?php

declare(strict_types=1);

namespace App\Enrichment;

final class RetryPolicy
{
	public const int MaxAttempts = 5;

	private const array Delays = [1 => 30, 2 => 120, 3 => 600, 4 => 3600];

	public static function delay(int $attempt): int
	{
		return self::Delays[$attempt] ?? self::Delays[4];
	}
}
