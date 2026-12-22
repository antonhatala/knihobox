<?php

declare(strict_types=1);

use App\Enrichment\GoogleBooksCatalog;
use App\Enrichment\RetryableEnrichmentException;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;
use Tests\Helpers\FakeHttpClient;

require __DIR__ . '/../bootstrap.php';

function google(string $fixture): Response
{
	return new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents(__DIR__ . "/../fixtures/google/$fixture.json"));
}

test('builds query', function (): void {
	$http = new FakeHttpClient([google('empty')]);
	(new GoogleBooksCatalog($http, 'gb-test-key'))->search('Saturnin', 'Jirotka');
	$uri = $http->requests[0]->getUri();
	Assert::same('https', $uri->getScheme());
	Assert::same('www.googleapis.com', $uri->getHost());
	Assert::same('/books/v1/volumes', $uri->getPath());
	Assert::contains('q=intitle%3ASaturnin+inauthor%3AJirotka', $uri->getQuery());
	Assert::contains('maxResults=10', $uri->getQuery());
	Assert::contains('printType=books', $uri->getQuery());
	Assert::contains('key=gb-test-key', $uri->getQuery());
});

test('multi word values are quoted and author is optional', function (): void {
	$http = new FakeHttpClient([google('empty')]);
	(new GoogleBooksCatalog($http, ''))->search('Jméno růže', null);
	$query = $http->requests[0]->getUri()->getQuery();
	parse_str($query, $params);
	Assert::same('intitle:"Jméno růže"', $params['q']);
	Assert::false(isset($params['key']));
});

test('normalizes cover url', function (): void {
	$hits = (new GoogleBooksCatalog(new FakeHttpClient([google('volumes')]), 'k'))->search('Saturnin', 'Jirotka');
	Assert::same('https://books.google.com/books/content?id=testVol0001&printsec=frontcover&img=1&zoom=1&source=gbs_api', $hits[0]->coverUrl);
	Assert::same('testVol0001', $hits[0]->volumeId);
	Assert::same(2022, $hits[0]->publishedYear);
	Assert::same(['Zdeněk Jirotka'], $hits[0]->authors);
	Assert::same('https://books.google.com/books/content?id=testVol0002&printsec=frontcover&img=1&zoom=1&source=gbs_api', $hits[1]->coverUrl);
	Assert::same(2008, $hits[1]->publishedYear);
});

test('hit without cover has null url', function (): void {
	$hits = (new GoogleBooksCatalog(new FakeHttpClient([google('volumes')]), 'k'))->search('Saturnin', null);
	Assert::count(3, $hits);
	Assert::null($hits[2]->coverUrl);
	Assert::null($hits[2]->publishedYear);
	Assert::same([], $hits[2]->authors);
});

test('empty result', function (): void {
	Assert::same([], (new GoogleBooksCatalog(new FakeHttpClient([google('empty')]), 'k'))->search('Nic', null));
});

test('server error is retryable', function (): void {
	foreach ([503, 429, 500] as $status) {
		Assert::exception(static fn() => (new GoogleBooksCatalog(new FakeHttpClient([$status]), 'k'))->search('Saturnin', null), RetryableEnrichmentException::class);
	}
	$network = new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', 'https://www.googleapis.com'));
	Assert::exception(static fn() => (new GoogleBooksCatalog(new FakeHttpClient([$network]), 'k'))->search('Saturnin', null), RetryableEnrichmentException::class);
	Assert::exception(static fn() => (new GoogleBooksCatalog(new FakeHttpClient([new Response(200, [], 'not json')]), 'k'))->search('Saturnin', null), RetryableEnrichmentException::class);
});

test('isbns from industry identifiers', function (): void {
	$hits = (new GoogleBooksCatalog(new FakeHttpClient([google('volumes')]), 'k'))->search('Saturnin', null);
	Assert::same(['9788000000008'], $hits[0]->isbns);
	Assert::same([], $hits[1]->isbns);
});

test('large cover from volume detail', function (): void {
	$http = new FakeHttpClient([google('volume')]);
	Assert::same('https://books.google.com/books/content?id=Vym&printsec=frontcover&img=1&zoom=4', (new GoogleBooksCatalog($http, 'gb-test-key'))->largeCover('Vym'));
	$uri = $http->requests[0]->getUri();
	Assert::same('www.googleapis.com', $uri->getHost());
	Assert::same('/books/v1/volumes/Vym', $uri->getPath());
	Assert::same('key=gb-test-key', $uri->getQuery());
});

test('large cover missing gives null', function (): void {
	$bare = new Response(200, [], '{"id": "Vym", "volumeInfo": {"title": "Vymyšlená kniha"}}');
	Assert::null((new GoogleBooksCatalog(new FakeHttpClient([$bare]), 'k'))->largeCover('Vym'));
	Assert::exception(static fn() => (new GoogleBooksCatalog(new FakeHttpClient([503]), 'k'))->largeCover('Vym'), RetryableEnrichmentException::class);
});
