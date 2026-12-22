<?php

declare(strict_types=1);

namespace App\Latte;

use App\Book\ReadDate;
use App\Support\Clock;
use App\Support\CzechDate;
use App\Support\Plural;
use Latte\Extension;

final class CzechExtension extends Extension
{
	public function __construct(
		private readonly Clock $clock,
	) {
	}

	public function getFilters(): array
	{
		return [
			'books' => Plural::books(...),
			'booksWord' => Plural::booksWord(...),
			'czechLong' => CzechDate::long(...),
			'czechFormLabel' => fn(ReadDate $date): string => CzechDate::formLabel($date, $this->clock->now()),
		];
	}

	public function getFunctions(): array
	{
		return [
			'timelineLabel' => fn(ReadDate $date): array => CzechDate::timelineLabel($date, $this->clock->now()),
		];
	}
}
