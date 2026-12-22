<?php

declare(strict_types=1);

namespace App\Stats;

final readonly class Stats
{
	/**
	 * @param list<CategoryCount> $top
	 * @param list<CategoryCount> $rest
	 * @param list<YearCount> $years
	 * @param list<int> $availableYears
	 */
	public function __construct(
		public int $total,
		public ?int $firstYear,
		public int $averagePerYear,
		public array $top,
		public array $rest,
		public array $years,
		public ?int $bestYear,
		public ?int $selectedYear,
		public array $availableYears,
	) {
	}

	public function maxYearCount(): int
	{
		return max([1, ...array_map(static fn(YearCount $y): int => $y->count, $this->years)]);
	}
}
