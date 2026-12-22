<?php

declare(strict_types=1);

namespace App\Backup;

use App\Database\Db;
use App\Database\Row;
use App\Profile\Profile;
use App\Support\Clock;

final class BackupRunner
{
	private const int RetentionSeconds = 30 * 24 * 3600;

	public function __construct(
		private readonly Db $db,
		private readonly BackupStorage $storage,
		private readonly Clock $clock,
		private readonly string $varDir,
		private readonly string $tempDir,
	) {
	}

	public function run(): BackupReport
	{
		$this->uploadDatabase();

		return new BackupReport(
			true,
			$this->uploadPhotos(),
			$this->pruneDatabaseCopies(),
			$this->prunePhotos(),
		);
	}

	private function uploadDatabase(): void
	{
		$name = 'knihobox-' . $this->clock->now()->format('Y-m-d') . '.db';
		$snapshot = rtrim($this->tempDir, '/') . '/' . $name;
		if (is_file($snapshot)) {
			unlink($snapshot);
		}

		try {
			$this->db->execute('VACUUM INTO ?', [$snapshot]);
			$this->storage->put('db/' . $name, $snapshot);
		} finally {
			if (is_file($snapshot)) {
				unlink($snapshot);
			}
		}
	}

	private function pruneDatabaseCopies(): int
	{
		$limit = $this->clock->now()->getTimestamp() - self::RetentionSeconds;
		$pruned = 0;
		foreach ($this->storage->list('db') as $file) {
			if ($file->createdAt->getTimestamp() < $limit && preg_match('~^knihobox-\d{4}-\d{2}-\d{2}\.db$~D', $file->name) === 1) {
				$this->storage->delete('db/' . $file->name);
				$pruned++;
			}
		}

		return $pruned;
	}

	private function uploadPhotos(): int
	{
		$uploaded = 0;
		foreach (Profile::cases() as $profile) {
			$dir = rtrim($this->varDir, '/') . '/photos/' . $profile->value;
			if (!is_dir($dir)) {
				continue;
			}

			$remote = [];
			foreach ($this->storage->list('photos/' . $profile->value) as $file) {
				$remote[$file->name] = true;
			}

			foreach (scandir($dir) ?: [] as $name) {
				if (preg_match('~^[0-9a-f]{32}\.(jpg|png|webp)$~D', $name) !== 1 || isset($remote[$name])) {
					continue;
				}

				$this->storage->put('photos/' . $profile->value . '/' . $name, $dir . '/' . $name);
				$uploaded++;
			}
		}

		return $uploaded;
	}

	private function prunePhotos(): int
	{
		$limit = $this->clock->now()->getTimestamp() - self::RetentionSeconds;
		$pruned = 0;
		foreach ($this->db->fetchAll('SELECT path FROM photo_deleted WHERE deleted_at < ?', [$limit]) as $row) {
			$path = Row::string($row['path']);
			if (preg_match('~^(anton|anna)/[0-9a-f]{32}\.(jpg|png|webp)$~D', $path) === 1) {
				$this->storage->delete('photos/' . $path);
			}

			$this->db->execute('DELETE FROM photo_deleted WHERE path = ?', [$path]);
			$pruned++;
		}

		return $pruned;
	}
}
