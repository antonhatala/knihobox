<?php

declare(strict_types=1);

namespace App\Cover;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class CoverHttpClientFactory
{
	public static function create(?callable $handler = null): Client
	{
		$options = [
			'timeout' => 15,
			'connect_timeout' => 5,
			'headers' => ['User-Agent' => Web::UserAgent],
			'on_headers' => self::rejectLarge(...),
			'progress' => self::stopLarge(...),
		];
		if ($handler !== null) {
			$options['handler'] = HandlerStack::create($handler);
		}

		return new Client($options);
	}

	public static function rejectLarge(ResponseInterface $response): void
	{
		$declared = $response->getHeaderLine('Content-Length');
		if ($declared !== '' && (int) $declared > CoverFiles::MaxBytes) {
			throw new RuntimeException('Odpověď je příliš velká.');
		}
	}

	public static function stopLarge(int $downloadTotal, int $downloaded): void
	{
		if ($downloadTotal > CoverFiles::MaxBytes || $downloaded > CoverFiles::MaxBytes) {
			throw new RuntimeException('Odpověď je příliš velká.');
		}
	}
}
