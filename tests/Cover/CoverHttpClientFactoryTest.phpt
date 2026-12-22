<?php

declare(strict_types=1);

use App\Cover\CoverFiles;
use App\Cover\CoverHttpClientFactory;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;
use Tests\Helpers\Images;

require __DIR__ . '/../bootstrap.php';

function storeWith(Response $response): ?string
{
	$client = CoverHttpClientFactory::create(new MockHandler([$response]));

	return (new CoverFiles(sys_get_temp_dir() . '/knihobox-http-' . bin2hex(random_bytes(6)), $client))->store('https://example.com/a');
}

test('declared oversized body is refused before the transfer', function (): void {
	$response = new Response(200, ['Content-Length' => (string) (CoverFiles::MaxBytes + 1), 'Content-Type' => 'image/png'], Images::png(300, 450));
	$client = CoverHttpClientFactory::create(new MockHandler([$response]));
	Assert::exception(static fn() => $client->sendRequest(new GuzzleHttp\Psr7\Request('GET', 'https://example.com/a')), Psr\Http\Client\ClientExceptionInterface::class);
});

test('transfer stops once it passes the limit', function (): void {
	Assert::exception(static fn() => CoverHttpClientFactory::stopLarge(0, CoverFiles::MaxBytes + 1), RuntimeException::class);
	CoverHttpClientFactory::stopLarge(0, CoverFiles::MaxBytes);
	Assert::true(true);
});

test('normal cover passes through the client', function (): void {
	Assert::notNull(storeWith(new Response(200, ['Content-Type' => 'image/png'], Images::png(300, 450))));
});
