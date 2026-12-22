<?php

declare(strict_types=1);

namespace App\Backup;

interface BackupStorage
{
	public function put(string $remotePath, string $localFile): void;

	/** @return list<RemoteFile> */
	public function list(string $remoteDir): array;

	public function delete(string $remotePath): void;
}
