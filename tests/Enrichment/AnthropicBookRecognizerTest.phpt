<?php

declare(strict_types=1);

use Anthropic\Client;
use App\Category\Category;
use App\Enrichment\AnthropicBookRecognizer;
use App\Enrichment\PermanentEnrichmentException;
use App\Enrichment\RetryableEnrichmentException;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;
use Tests\Helpers\FakeHttpClient;

require __DIR__ . '/../bootstrap.php';

/** @param list<int|Throwable|\Psr\Http\Message\ResponseInterface> $responses */
function recognizer(array $responses): AnthropicBookRecognizer
{
	return withHttp($responses)[0];
}

/**
 * @param list<int|Throwable|\Psr\Http\Message\ResponseInterface> $responses
 * @return array{AnthropicBookRecognizer, FakeHttpClient}
 */
function withHttp(array $responses): array
{
	$http = new FakeHttpClient($responses);

	return [new AnthropicBookRecognizer(new Client(apiKey: 'test-key', requestOptions: ['transporter' => $http, 'maxRetries' => 0])), $http];
}

function dig(mixed $data, string|int ...$keys): mixed
{
	foreach ($keys as $key) {
		if (!is_array($data) || !array_key_exists($key, $data)) {
			return null;
		}
		$data = $data[$key];
	}

	return $data;
}

function fixture(string $name, int $status = 200): Response
{
	return new Response($status, ['Content-Type' => 'application/json'], (string) file_get_contents(__DIR__ . "/../fixtures/anthropic/$name.json"));
}

/** @return list<Category> */
function categories(): array
{
	return [
		new Category(10, 'Román', 'roman', '#9B2226', 'romány', false),
		new Category(11, 'Detektivka a thriller', 'detektivka-a-thriller', '#264653', 'detektivky a thrillery', false),
	];
}

function sentBody(FakeHttpClient $http): mixed
{
	return json_decode((string) $http->requests[0]->getBody(), true);
}

test('sends image with schema and fallback', function (): void {
	[$recognizer, $http] = withHttp([fixture('ok')]);
	$recognizer->recognizePhoto(__DIR__ . '/../fixtures/cover.jpg', categories());
	$body = sentBody($http);
	Assert::same('claude-opus-5-6', dig($body, 'model'));
	Assert::same('high', dig($body, 'output_config', 'effort'));
	Assert::same(16000, dig($body, 'max_tokens'));
	Assert::same('json_schema', dig($body, 'output_config', 'format', 'type'));
	Assert::false(dig($body, 'output_config', 'format', 'schema', 'additionalProperties'));
	Assert::same('default', dig($body, 'fallbacks'));
	Assert::null(dig($body, 'thinking'));
	Assert::contains('server-side-fallback-2026-07-01', $http->requests[0]->getHeaderLine('anthropic-beta'));
	Assert::same('image', dig($body, 'messages', 0, 'content', 0, 'type'));
	Assert::same('image/jpeg', dig($body, 'messages', 0, 'content', 0, 'source', 'media_type'));
	Assert::same(base64_encode((string) file_get_contents(__DIR__ . '/../fixtures/cover.jpg')), dig($body, 'messages', 0, 'content', 0, 'source', 'data'));
	$text = json_encode($body, JSON_UNESCAPED_UNICODE);
	Assert::contains('Román', (string) $text);
	Assert::contains('Detektivka a thriller', (string) $text);
	Assert::contains('detektivky a thrillery', (string) $text);
});

test('parses recognition', function (): void {
	$r = recognizer([fixture('ok')])->recognizePhoto(__DIR__ . '/../fixtures/cover.jpg', categories());
	Assert::true($r->readable);
	Assert::same('Saturnin', $r->title);
	Assert::same(['Zdeněk Jirotka'], $r->authors);
	Assert::same('Román', $r->category);
	Assert::same('romány', $r->categoryPhrase);
	Assert::false($r->newCategory);
});

test('text is taken from first text block after fallback block', function (): void {
	$r = recognizer([fixture('new_category')])->describe('Kuchařka pro začátečníky', null, categories());
	Assert::same('Vaření', $r->category);
	Assert::true($r->newCategory);
});

test('schema failure is retryable', function (): void {
	Assert::exception(static fn() => recognizer([fixture('schema_failed')])->recognizePhoto(__DIR__ . '/../fixtures/cover.jpg', categories()), RetryableEnrichmentException::class);
});

test('refusal is permanent', function (): void {
	Assert::exception(static fn() => recognizer([fixture('refusal')])->recognizePhoto(__DIR__ . '/../fixtures/cover.jpg', categories()), PermanentEnrichmentException::class);
});

test('overloaded and rate limit are retryable', function (): void {
	foreach ([529, 429, 500, 503] as $status) {
		$error = new Response($status, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}');
		Assert::exception(static fn() => recognizer([$error])->describe('Saturnin', null, categories()), RetryableEnrichmentException::class);
	}
});

test('network error is retryable', function (): void {
	$error = new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('POST', 'https://api.anthropic.com/v1/messages'));
	Assert::exception(static fn() => recognizer([$error])->describe('Saturnin', null, categories()), RetryableEnrichmentException::class);
});

test('bad request is permanent', function (): void {
	$error = new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"bad"}}');
	Assert::exception(static fn() => recognizer([$error])->describe('Saturnin', null, categories()), PermanentEnrichmentException::class);
});

test('unreadable cover is permanent', function (): void {
	Assert::exception(static fn() => recognizer([fixture('unreadable')])->recognizePhoto(__DIR__ . '/../fixtures/cover.jpg', categories()), PermanentEnrichmentException::class);
});

test('describe sends text only', function (): void {
	[$recognizer, $http] = withHttp([fixture('ok')]);
	$recognizer->describe('Saturnin', 'Zdeněk Jirotka', categories());
	$text = (string) json_encode(dig(sentBody($http), 'messages'), JSON_UNESCAPED_UNICODE);
	Assert::notContains('"image"', $text);
	Assert::contains('Saturnin', $text);
	Assert::contains('Zdeněk Jirotka', $text);
});

test('describe asks to keep unknown books and their language', function (): void {
	[$recognizer, $http] = withHttp([fixture('ok')]);
	$recognizer->describe('Tichá zahrada', null, categories());
	$text = dig(sentBody($http), 'messages', 0, 'content', 0, 'text');
	Assert::type('string', $text);
	$text = is_string($text) ? $text : '';
	Assert::contains('Název: Tichá zahrada', $text);
	Assert::contains('Autor: neuveden', $text);
	Assert::contains('nepřekládej', $text);
	Assert::contains('prázdný seznam', $text);
	Assert::contains('nic nevymýšlej', $text);
});
