<?php

declare(strict_types=1);

use App\Cover\CoverLookupFailed;
use App\Cover\CoverOrigin;
use App\Cover\DobrovskyLookup;
use App\Cover\MartinusLookup;
use App\Cover\OpenLibraryLookup;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;
use Tests\Helpers\FakeHttpClient;

require __DIR__ . '/../bootstrap.php';

function page(string $fixture): Response
{
	return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], (string) file_get_contents(__DIR__ . "/../fixtures/covers/$fixture.html"));
}

test('dobrovsky follows redirect to product', function (): void {
	$http = new FakeHttpClient([new Response(302, ['Location' => 'https://www.knihydobrovsky.cz/kniha/vymyslena-kniha-1']), page('dobrovsky-product')]);
	$lookup = new DobrovskyLookup($http);
	Assert::same(CoverOrigin::Dobrovsky, $lookup->origin());
	Assert::same('https://www.knihydobrovsky.cz/thumbs/og-image/mod_eshop/produkty/v/vymyslena-kniha-9788000000008.jpg', $lookup->coverUrl('9788000000008'));
	Assert::same('https://www.knihydobrovsky.cz/vyhledavani?search=9788000000008', (string) $http->requests[0]->getUri());
	Assert::same('https://www.knihydobrovsky.cz/kniha/vymyslena-kniha-1', (string) $http->requests[1]->getUri());
	Assert::same('Knihobox/1.0', $http->requests[0]->getHeaderLine('User-Agent'));
});

test('dobrovsky miss gives nothing', function (): void {
	Assert::null((new DobrovskyLookup(new FakeHttpClient([page('dobrovsky-search')])))->coverUrl('9788000000008'));
	Assert::null((new DobrovskyLookup(new FakeHttpClient([page('dobrovsky-product')])))->coverUrl('9788000000015'));
});

test('dobrovsky redirect elsewhere ignored', function (): void {
	$http = new FakeHttpClient([new Response(302, ['Location' => 'https://example.com/kniha'])]);
	Assert::null((new DobrovskyLookup($http))->coverUrl('9788000000008'));
	Assert::count(1, $http->requests);
});

test('martinus reads product page', function (): void {
	$http = new FakeHttpClient([page('martinus-search'), page('martinus-product')]);
	$lookup = new MartinusLookup($http);
	Assert::same(CoverOrigin::Martinus, $lookup->origin());
	Assert::same('https://mrtns.sk/tovar/_l/1/l1.jpg?v=1', $lookup->coverUrl('9788000000008'));
	Assert::same('https://www.martinus.cz/search?q=9788000000008', (string) $http->requests[0]->getUri());
	Assert::same('https://www.martinus.cz/1-vymyslena-kniha/kniha', (string) $http->requests[1]->getUri());
});

test('martinus ignores product with other isbn', function (): void {
	Assert::null((new MartinusLookup(new FakeHttpClient([page('martinus-search'), page('martinus-product-other')])))->coverUrl('9788000000008'));
	Assert::null((new MartinusLookup(new FakeHttpClient([page('dobrovsky-search')])))->coverUrl('9788000000008'));
});

test('open library url without request', function (): void {
	$lookup = new OpenLibraryLookup;
	Assert::same(CoverOrigin::OpenLibrary, $lookup->origin());
	Assert::same('https://covers.openlibrary.org/b/isbn/9788000000008-L.jpg?default=false', $lookup->coverUrl('9788000000008'));
});

test('shop failure', function (): void {
	$network = new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', 'https://www.knihydobrovsky.cz'));
	Assert::exception(static fn() => (new DobrovskyLookup(new FakeHttpClient([503])))->coverUrl('9788000000008'), CoverLookupFailed::class, 'Dobrovský: HTTP 503');
	Assert::exception(static fn() => (new DobrovskyLookup(new FakeHttpClient([$network])))->coverUrl('9788000000008'), CoverLookupFailed::class, 'Dobrovský: GuzzleHttp\Exception\ConnectException');
	Assert::exception(static fn() => (new MartinusLookup(new FakeHttpClient([503])))->coverUrl('9788000000008'), CoverLookupFailed::class, 'Martinus: HTTP 503');
	Assert::exception(static fn() => (new MartinusLookup(new FakeHttpClient([page('martinus-search'), 503])))->coverUrl('9788000000008'), CoverLookupFailed::class, 'Martinus: HTTP 503');
});
