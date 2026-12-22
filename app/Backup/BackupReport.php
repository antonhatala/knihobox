<?php

declare(strict_types=1);

namespace App\Backup;

final readonly class BackupReport
{
	public function __construct(
		public bool $dbUploaded,
		public int $photosUploaded,
		public int $dbPruned,
		public int $photosPruned,
	) {
	}
}
