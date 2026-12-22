<?php

declare(strict_types=1);

namespace App\Backup;

use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class BunnyBackupStorage implements BackupStorage
{
	private readonly string $baseUrl;

	public function __construct(
		private readonly ClientInterface $http,
		string $endpoint,
		string $zone,
		private readonly string $password,
	) {
		$host = trim((string) preg_replace('~^https?://~i', '', trim($endpoint)), '/');
		if ($host === '' || trim($zone) === '' || $password === '') {
			throw new RuntimeException('Zálohy nejsou nastavené: chybí BACKUP_STORAGE_ENDPOINT, BACKUP_STORAGE_ZONE nebo BACKUP_STORAGE_PASSWORD.');
		}

		$this->baseUrl = 'https://' . $host . '/' . rawurlencode(trim($zone, '/ '));
	}

	public function put(string $remotePath, string $localFile): void
	{
		$stream = @fopen($localFile, 'rb');
		if ($stream === false) {
			throw new RuntimeException("Soubor pro zálohu nejde otevřít: {$localFile}");
		}

		$request = (new Request('PUT', $this->url(self::filePath($remotePath))))
			->withHeader('Content-Type', 'application/octet-stream')
			->withHeader('Checksum', strtoupper((string) hash_file('sha256', $localFile)))
			->withBody(Utils::streamFor($stream));
		$this->send($request, [200, 201], 'PUT', $remotePath);
	}

	public function list(string $remoteDir): array
	{
		$dir = self::dirPath($remoteDir);
		$response = $this->send(new Request('GET', $this->url($dir)), [200, 404], 'GET', $dir);
		if ($response->getStatusCode() === 404) {
			return [];
		}

		$data = json_decode((string) $response->getBody(), true);
		if (!is_array($data)) {
			throw new RuntimeException("Bunny Storage vrátil nečitelný výpis {$dir}.");
		}

		$utc = new DateTimeZone('UTC');
		$files = [];
		foreach ($data as $item) {
			if (!is_array($item) || ($item['IsDirectory'] ?? false) !== false || !is_string($item['ObjectName'] ?? null) || !is_string($item['DateCreated'] ?? null)) {
				continue;
			}

			$created = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', substr($item['DateCreated'], 0, 19), $utc);
			if ($created !== false) {
				$files[] = new RemoteFile($item['ObjectName'], $created);
			}
		}

		return $files;
	}

	public function delete(string $remotePath): void
	{
		$this->send(new Request('DELETE', $this->url(self::filePath($remotePath))), [200, 404], 'DELETE', $remotePath);
	}

	private function url(string $path): string
	{
		return $this->baseUrl . '/' . implode('/', array_map(rawurlencode(...), explode('/', $path)));
	}

	/** @param list<int> $expected */
	private function send(RequestInterface $request, array $expected, string $method, string $path): ResponseInterface
	{
		try {
			$response = $this->http->sendRequest($request->withHeader('AccessKey', $this->password));
		} catch (ClientExceptionInterface) {
			throw new RuntimeException("Bunny Storage: síťová chyba při {$method} {$path}.");
		}

		if (!in_array($response->getStatusCode(), $expected, true)) {
			throw new RuntimeException("Bunny Storage: HTTP {$response->getStatusCode()} při {$method} {$path}.");
		}

		return $response;
	}

	private static function filePath(string $path): string
	{
		if (preg_match('~^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$~D', $path) !== 1 || preg_match('~(^|/)\.\.?(/|$)~', $path) === 1) {
			throw new InvalidArgumentException("Neplatná cesta v záloze: {$path}");
		}

		return $path;
	}

	private static function dirPath(string $dir): string
	{
		return self::filePath(trim($dir, '/')) . '/';
	}
}
