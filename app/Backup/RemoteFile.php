<?php

declare(strict_types=1);

namespace App\Backup;

use DateTimeImmutable;

final readonly class RemoteFile
{
	public function __construct(
		public string $name,
		public DateTimeImmutable $createdAt,
	) {
	}
}
