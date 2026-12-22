<?php

declare(strict_types=1);

namespace App\Enrichment;

use Anthropic\Client;
use GuzzleHttp\Client as Guzzle;
use RuntimeException;

final class AnthropicClientFactory
{
	public static function create(#[\SensitiveParameter] string $apiKey): Client
	{
		if ($apiKey === '') {
			throw new RuntimeException('Chybí ANTHROPIC_API_KEY.');
		}

		return new Client(apiKey: $apiKey, requestOptions: [
			'transporter' => new Guzzle(['timeout' => 120, 'connect_timeout' => 10]),
			'maxRetries' => 1,
		]);
	}
}
