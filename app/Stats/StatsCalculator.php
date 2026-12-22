<?php

declare(strict_types=1);

namespace App\Stats;

use App\Category\CategoryRepository;
use App\Database\Db;
use App\Database\Row;
use App\Profile\Profile;
use App\Support\Clock;
use Collator;

final class StatsCalculator
{
	private const int TopSize = 5;

	private const string Finished = "profile = ? AND list = 'read' AND unfinished = 0 AND read_on IS NOT NULL";

	public function __construct(
		private readonly Db $db,
		private readonly CategoryRepository $categories,
		private readonly Clock $clock,
	) {
	}

	public function forProfile(Profile $profile, ?int $year): Stats
	{
		$perYear = [];
		foreach ($this->db->fetchAll('SELECT CAST(substr(read_on, 1, 4) AS INTEGER) AS y, COUNT(*) AS n FROM book WHERE ' . self::Finished . ' GROUP BY y ORDER BY y', [$profile->value]) as $row) {
			$perYear[Row::int($row['y'])] = Row::int($row['n']);
		}

		$total = array_sum($perYear);
		$currentYear = (int) $this->clock->now()->format('Y');
		$firstYear = $perYear !== [] ? min(array_keys($perYear)) : null;
		$availableYears = array_keys($perYear);
		rsort($availableYears);
		$selectedYear = $year !== null && isset($perYear[$year]) ? $year : null;

		$years = [];
		if ($firstYear !== null) {
			for ($y = $firstYear; $y <= max($currentYear, ...$availableYears); $y++) {
				$years[] = new YearCount($y, $perYear[$y] ?? 0, $y === $currentYear);
			}
		}

		[$top, $rest] = $this->categoryCounts($profile, $selectedYear);

		return new Stats(
			$total,
			$firstYear,
			$this->average($perYear, $firstYear, $currentYear),
			$top,
			$rest,
			$years,
			$this->bestYear($years),
			$selectedYear,
			$availableYears,
		);
	}

	/** @param array<int, int> $perYear */
	private function average(array $perYear, ?int $firstYear, int $currentYear): int
	{
		if ($firstYear === null) {
			return 0;
		}

		if ($firstYear >= $currentYear) {
			return $perYear[$currentYear] ?? 0;
		}

		$sum = 0;
		for ($y = $firstYear; $y < $currentYear; $y++) {
			$sum += $perYear[$y] ?? 0;
		}

		return (int) round($sum / ($currentYear - $firstYear));
	}

	/** @param list<YearCount> $years */
	private function bestYear(array $years): ?int
	{
		$best = null;
		foreach ($years as $year) {
			if ($year->count > 0 && ($best === null || $year->count >= $best->count)) {
				$best = $year;
			}
		}

		return $best?->year;
	}

	/** @return array{list<CategoryCount>, list<CategoryCount>} */
	private function categoryCounts(Profile $profile, ?int $year): array
	{
		$sql = 'SELECT category_id, COUNT(*) AS n FROM book WHERE ' . self::Finished . ' AND category_id IS NOT NULL';
		$params = [$profile->value];
		if ($year !== null) {
			$sql .= ' AND substr(read_on, 1, 4) = ?';
			$params[] = (string) $year;
		}

		$counts = [];
		foreach ($this->db->fetchAll($sql . ' GROUP BY category_id', $params) as $row) {
			$counts[Row::int($row['category_id'])] = Row::int($row['n']);
		}

		$items = [];
		foreach ($this->categories->all() as $category) {
			if (isset($counts[$category->id])) {
				$items[] = new CategoryCount($category->id, $category->name, $category->color, $category->phrase, $counts[$category->id]);
			}
		}

		$collator = new Collator('cs_CZ');
		usort($items, static fn(CategoryCount $a, CategoryCount $b): int => $b->count <=> $a->count ?: (int) $collator->compare($a->name, $b->name));

		return [array_slice($items, 0, self::TopSize), array_slice($items, self::TopSize)];
	}
}
