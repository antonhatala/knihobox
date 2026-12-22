<?php

declare(strict_types=1);

namespace App\Enrichment;

final readonly class Job
{
	public function __construct(
		public int $id,
		public int $bookId,
		public JobKind $kind,
		public int $attempts,
		public int $lockedUntil,
	) {
	}
}
