<?php

declare(strict_types=1);

namespace Tests\Helpers;

use Throwable;
use Tracy\ILogger;

final class MemoryLogger implements ILogger
{
	/** @var list<string> */
	public array $lines = [];

	public function log(mixed $value, string $level = self::INFO): void
	{
		$this->lines[] = $level . ': ' . ($value instanceof Throwable ? $value->getMessage() : (is_scalar($value) ? (string) $value : get_debug_type($value)));
	}

	/** @return list<string> */
	public function problems(): array
	{
		return array_values(array_filter($this->lines, static fn(string $line): bool => !str_starts_with($line, self::INFO . ': ')));
	}
}
