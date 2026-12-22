<?php

declare(strict_types=1);

use App\Cover\CoverLookupFailed;
use App\Cover\Edition;
use App\Cover\KnihovnyCzCatalog;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;
use Tests\Helpers\FakeHttpClient;

require __DIR__ . '/../bootstrap.php';

function library(): Response
{
	return new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents(__DIR__ . '/../fixtures/covers/knihovny.json'));
}

test('query', function (): void {
	$http = new FakeHttpClient([library(), library()]);
	$catalog = new KnihovnyCzCatalog($http);
	$catalog->editions('Vymyšlená (kniha)', 'Jan Novák, Eva "Nová"');
	$catalog->editions('Vymyšlená kniha', null);

	$uri = $http->requests[0]->getUri();
	Assert::same('https://www.knihovny.cz/api/v1/search', $uri->getScheme() . '://' . $uri->getHost() . $uri->getPath());
	$query = rawurldecode($uri->getQuery());
	Assert::contains('lookfor=title:(Vymyšlená kniha) AND author:(Novák)', str_replace('+', ' ', $query));
	Assert::contains('type=AllFields', $query);
	Assert::contains('limit=20', $query);
	Assert::contains('sort=relevance', $query);
	Assert::contains('filter[]=language:"Czech"', $query);
	Assert::contains('filter[]=record_format_facet_mv:"0/BOOKS/"', $query);
	foreach (['title', 'isbns', 'cnb', 'publicationDates'] as $field) {
		Assert::contains("field[]=$field", $query);
	}

	Assert::contains('lookfor=title:(Vymyšlená kniha)&', str_replace('+', ' ', rawurldecode($http->requests[1]->getUri()->getQuery())));
});

test('editions with cnb first, newest first, max three', function (): void {
	$editions = (new KnihovnyCzCatalog(new FakeHttpClient([library()])))->editions('Vymyšlená kniha', 'Jan Novák');
	Assert::equal([new Edition('9788000000008', 2014), new Edition('9788000000022', 2009), new Edition('9788000000015', 2026)], $editions);
});

test('title before colon is compared', function (): void {
	$editions = (new KnihovnyCzCatalog(new FakeHttpClient([library()])))->editions('Vymyšlená kniha: příběh', null);
	Assert::count(3, $editions);
	Assert::same([], (new KnihovnyCzCatalog(new FakeHttpClient([library()])))->editions('Kniha jiná', null));
});

test('failure', function (): void {
	Assert::exception(static fn() => (new KnihovnyCzCatalog(new FakeHttpClient([500])))->editions('Vymyšlená kniha', null), CoverLookupFailed::class, 'knihovny.cz: HTTP 500');
	$network = new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', 'https://www.knihovny.cz'));
	Assert::exception(static fn() => (new KnihovnyCzCatalog(new FakeHttpClient([$network])))->editions('Vymyšlená kniha', null), CoverLookupFailed::class, 'knihovny.cz: GuzzleHttp\Exception\ConnectException');
	Assert::exception(static fn() => (new KnihovnyCzCatalog(new FakeHttpClient([new Response(200, [], 'není json')])))->editions('Vymyšlená kniha', null), CoverLookupFailed::class, 'knihovny.cz: neplatný JSON');
});

test('feminine surname retried without suffix', function (): void {
	$empty = new Response(200, ['Content-Type' => 'application/json'], '{"resultCount":0,"records":[],"status":"OK"}');
	$http = new FakeHttpClient([$empty, library()]);
	Assert::count(3, (new KnihovnyCzCatalog($http))->editions('Vymyšlená kniha. Druhá věta', 'Eva Nováková'));
	Assert::count(2, $http->requests);
	Assert::contains('lookfor=title:(Vymyšlená kniha) AND author:(Nováková)&', str_replace('+', ' ', rawurldecode($http->requests[0]->getUri()->getQuery())));
	Assert::contains('lookfor=title:(Vymyšlená kniha) AND author:(Novák)&', str_replace('+', ' ', rawurldecode($http->requests[1]->getUri()->getQuery())));
});

test('longer catalog title only with author and only when nothing closer exists', function (): void {
	$longer = static fn(): Response => new Response(200, ['Content-Type' => 'application/json'], '{"resultCount":2,"records":[{"title":"Vymyšlená kniha jsi ty : román","isbns":["9788000000008"]},{"title":"Vymyšlená kniha v praxi","isbns":["9788000000015"]}],"status":"OK"}');
	Assert::count(2, (new KnihovnyCzCatalog(new FakeHttpClient([$longer()])))->editions('Vymyšlená kniha', 'Jan Novák'));
	Assert::same([], (new KnihovnyCzCatalog(new FakeHttpClient([$longer()])))->editions('Vymyšlená kniha', null));
	Assert::count(3, (new KnihovnyCzCatalog(new FakeHttpClient([library()])))->editions('Vymyšlená kniha', 'Jan Novák'));
});
