<?php

declare(strict_types=1);

namespace App\Stats;

final readonly class YearCount
{
	public function __construct(
		public int $year,
		public int $count,
		public bool $current,
	) {
	}
}
