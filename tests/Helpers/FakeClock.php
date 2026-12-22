<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Support\Clock;
use DateTimeImmutable;
use DateTimeZone;

final class FakeClock implements Clock
{
	private DateTimeImmutable $now;

	public function __construct(string $now = '2026-12-22T12:00:00+01:00')
	{
		$this->now = self::parse($now);
	}

	public function now(): DateTimeImmutable
	{
		return $this->now;
	}

	public function set(string $now): void
	{
		$this->now = self::parse($now);
	}

	public function advance(string $modifier): void
	{
		$this->now = $this->now->modify($modifier);
	}

	private static function parse(string $now): DateTimeImmutable
	{
		return (new DateTimeImmutable($now))->setTimezone(new DateTimeZone('Europe/Prague'));
	}
}
