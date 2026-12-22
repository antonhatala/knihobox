<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Backup\BackupStorage;
use App\Backup\RemoteFile;
use DateTimeImmutable;

final class FakeBackupStorage implements BackupStorage
{
	/** @var array<string, array{content: string, createdAt: DateTimeImmutable}> */
	public array $files = [];

	/** @var list<string> */
	public array $deleted = [];

	public function __construct(
		private readonly FakeClock $clock,
	) {
	}

	public function seed(string $remotePath, string $createdAt, string $content = 'x'): void
	{
		$this->files[$remotePath] = ['content' => $content, 'createdAt' => new DateTimeImmutable($createdAt)];
	}

	public function put(string $remotePath, string $localFile): void
	{
		$this->files[$remotePath] = ['content' => (string) file_get_contents($localFile), 'createdAt' => $this->clock->now()];
	}

	public function list(string $remoteDir): array
	{
		$prefix = rtrim($remoteDir, '/') . '/';
		$result = [];
		foreach ($this->files as $path => $file) {
			if (str_starts_with($path, $prefix) && !str_contains(substr($path, strlen($prefix)), '/')) {
				$result[] = new RemoteFile(substr($path, strlen($prefix)), $file['createdAt']);
			}
		}

		return $result;
	}

	public function delete(string $remotePath): void
	{
		$this->deleted[] = $remotePath;
		unset($this->files[$remotePath]);
	}
}
