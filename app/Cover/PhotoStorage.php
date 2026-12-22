<?php

declare(strict_types=1);

namespace App\Cover;

use App\Database\Db;
use App\Profile\Profile;
use App\Support\Clock;
use finfo;
use InvalidArgumentException;

final class PhotoStorage
{
	public const int MaxBytes = 10 * 1024 * 1024;

	private const array Extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

	public function __construct(
		private readonly string $baseDir,
		private readonly Db $db,
		private readonly Clock $clock,
	) {
	}

	public function store(Profile $profile, string $tmpPath): string
	{
		$size = is_file($tmpPath) ? filesize($tmpPath) : false;
		if ($size === false || $size === 0 || $size > self::MaxBytes) {
			throw new PhotoRejected;
		}

		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
		$extension = is_string($mime) ? (self::Extensions[$mime] ?? null) : null;
		if ($extension === null) {
			throw new PhotoRejected;
		}

		$relative = $profile->value . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
		$target = $this->absolutePath($relative);
		$dir = dirname($target);
		if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
			throw new PhotoRejected;
		}

		if (!copy($tmpPath, $target)) {
			throw new PhotoRejected;
		}

		return $relative;
	}

	public function absolutePath(string $relative): string
	{
		if (preg_match('~^(anton|anna)/[0-9a-f]{32}\.(jpg|png|webp)$~D', $relative) !== 1) {
			throw new InvalidArgumentException('Neplatná cesta k fotce.');
		}

		return rtrim($this->baseDir, '/') . '/' . $relative;
	}

	public function contentType(string $relative): string
	{
		return match (pathinfo($relative, PATHINFO_EXTENSION)) {
			'png' => 'image/png',
			'webp' => 'image/webp',
			default => 'image/jpeg',
		};
	}

	public function delete(string $relative): void
	{
		$absolute = $this->absolutePath($relative);
		if (is_file($absolute)) {
			unlink($absolute);
		}

		$this->db->execute(
			'INSERT INTO photo_deleted (path, deleted_at) VALUES (?, ?) ON CONFLICT (path) DO NOTHING',
			[$relative, $this->clock->now()->getTimestamp()],
		);
	}
}
