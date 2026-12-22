<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Stats\StatsCalculator;

final class StatsPresenter extends SecuredPresenter
{
	public function __construct(
		private readonly StatsCalculator $calculator,
	) {
		parent::__construct();
	}

	public function renderDefault(?string $year = null): void
	{
		$selected = $year !== null && preg_match('/^\d{4}$/D', $year) === 1 ? (int) $year : null;
		$stats = $this->calculator->forProfile($this->profile, $selected);
		$this->template->stats = $stats;
		$this->template->maxCategory = max(1, $stats->top[0]->count ?? 1);
		$this->template->maxYear = $stats->maxYearCount();
	}
}
