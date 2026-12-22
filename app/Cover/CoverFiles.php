<?php

declare(strict_types=1);

namespace App\Cover;

use finfo;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

final class CoverFiles
{
	public const int MaxBytes = 5 * 1024 * 1024;

	public const array Placeholders = ['0de4383ebad0adad5eeb8975cd796657', 'a64fa89d7ebc97075c1d363fc5fea71f', '2d08f1918bbe640c1e72976045429f1a'];

	private const int MaxRedirects = 3;

	private const int MinWidth = 100;

	private const float MinRatio = 0.9;

	private const float MaxRatio = 2.0;

	private const array Extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

	/** @param list<string> $rejectedMd5 */
	public function __construct(
		private readonly string $baseDir,
		private readonly ClientInterface $http,
		private readonly array $rejectedMd5 = self::Placeholders,
	) {
	}

	public function store(string $url): ?string
	{
		$body = $this->download($url);
		if ($body === null || in_array(md5($body), $this->rejectedMd5, true)) {
			return null;
		}

		$mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($body);
		$extension = is_string($mime) ? (self::Extensions[$mime] ?? null) : null;
		$size = getimagesizefromstring($body);
		if ($extension === null || $size === false || $size[0] < self::MinWidth) {
			return null;
		}

		$ratio = $size[1] / $size[0];
		if ($ratio < self::MinRatio || $ratio > self::MaxRatio) {
			return null;
		}

		$relative = substr(hash('sha256', $body), 0, 32) . '.' . $extension;
		$target = $this->absolutePath($relative);
		if (is_file($target)) {
			return $relative;
		}

		return $this->write($target, $body) ? $relative : null;
	}

	public function absolutePath(string $relative): string
	{
		if (preg_match('~^[0-9a-f]{32}\.(jpg|png|webp)$~D', $relative) !== 1) {
			throw new InvalidArgumentException('Neplatná cesta k obálce.');
		}

		return rtrim($this->baseDir, '/') . '/' . $relative;
	}

	public function isPlaceholder(string $relative): bool
	{
		return $this->exists($relative) && in_array(md5_file($this->absolutePath($relative)), $this->rejectedMd5, true);
	}

	public function exists(string $relative): bool
	{
		try {
			return is_file($this->absolutePath($relative));
		} catch (InvalidArgumentException) {
			return false;
		}
	}

	public function contentType(string $relative): string
	{
		return array_flip(self::Extensions)[pathinfo($relative, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
	}

	private function download(string $url): ?string
	{
		for ($hop = 0; $hop <= self::MaxRedirects; $hop++) {
			if (!str_starts_with($url, 'https://')) {
				return null;
			}

			try {
				$response = Web::get($this->http, $url, 'Obálka', 'image/*');
			} catch (CoverLookupFailed) {
				return null;
			}

			if (!Web::isRedirect($response)) {
				return $response->getStatusCode() === 200 ? self::body($response) : null;
			}

			$url = (string) UriResolver::resolve(new Uri($url), new Uri($response->getHeaderLine('Location')));
		}

		return null;
	}

	private static function body(ResponseInterface $response): ?string
	{
		$declared = $response->getHeaderLine('Content-Length');
		if ($declared !== '' && (int) $declared > self::MaxBytes) {
			return null;
		}

		$stream = $response->getBody();
		$body = '';
		while (!$stream->eof() && strlen($body) <= self::MaxBytes) {
			$chunk = $stream->read(65536);
			if ($chunk === '') {
				break;
			}

			$body .= $chunk;
		}

		return strlen($body) > self::MaxBytes || $body === '' ? null : $body;
	}

	private function write(string $target, string $body): bool
	{
		$dir = dirname($target);
		if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
			return false;
		}

		$temporary = $dir . '/.' . bin2hex(random_bytes(8)) . '.part';
		if (file_put_contents($temporary, $body) === false) {
			return false;
		}

		chmod($temporary, 0o664);
		if (!rename($temporary, $target)) {
			@unlink($temporary);

			return false;
		}

		return true;
	}
}
