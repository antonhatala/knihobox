<?php

declare(strict_types=1);

use App\Cover\CoverCandidate;
use App\Cover\CoverFiles;
use App\Cover\CoverFinder;
use App\Cover\CoverLookupFailed;
use App\Cover\CoverOrigin;
use App\Cover\Edition;
use App\Cover\FoundCover;
use App\Enrichment\CatalogHit;
use Tester\Assert;
use Tests\Helpers\FakeCatalog;
use Tests\Helpers\FakeImageServer;
use Tests\Helpers\FakeIsbnLookup;
use Tests\Helpers\FakeLibrary;
use Tests\Helpers\MemoryLogger;

require __DIR__ . '/../bootstrap.php';

const Isbn1 = '9788000000008';
const Isbn2 = '9788000000015';
const Isbn3 = '9788000000022';

/** @param list<string> $urls */
function server(array $urls): FakeImageServer
{
	$routes = [];
	foreach ($urls as $url) {
		$routes[$url] = FakeImageServer::cover($url);
	}

	return new FakeImageServer($routes);
}

/**
 * @param list<FakeIsbnLookup>|null $lookups
 * @return array{CoverFinder, MemoryLogger}
 */
function finder(FakeCatalog $catalog, FakeLibrary $library, FakeImageServer $server, ?array $lookups = null): array
{
	$dir = sys_get_temp_dir() . '/knihobox-finder-' . bin2hex(random_bytes(6));
	$logger = new MemoryLogger;
	$lookups ??= [new FakeIsbnLookup(CoverOrigin::Dobrovsky), new FakeIsbnLookup(CoverOrigin::Martinus), new FakeIsbnLookup(CoverOrigin::OpenLibrary)];

	return [new CoverFinder($catalog, $library, new CoverFiles($dir, $server), $logger, $lookups), $logger];
}

/**
 * @param list<FoundCover> $found
 * @return list<array{CoverOrigin, string, ?string, ?string, ?int}>
 */
function summary(array $found): array
{
	return array_map(static fn(FoundCover $cover): array => [$cover->source, $cover->url, $cover->volumeId, $cover->isbn, $cover->publishedYear], $found);
}

test('order google then shops then open library', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Vymyšlená kniha', ['Jan Novák'], 2020, 'https://g/thumb1', [Isbn1])], ['vol1' => 'https://g/large1']);
	$lookups = [
		new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn2 => 'https://d/2', Isbn1 => 'https://d/1']),
		new FakeIsbnLookup(CoverOrigin::Martinus, [Isbn2 => 'https://m/2']),
		new FakeIsbnLookup(CoverOrigin::OpenLibrary, [Isbn2 => 'https://o/2', Isbn1 => 'https://o/1']),
	];
	[$finder] = finder($catalog, new FakeLibrary([new Edition(Isbn2, 2014)]), server(['https://g/large1', 'https://d/2', 'https://m/2', 'https://o/2', 'https://d/1', 'https://o/1']), $lookups);
	$found = $finder->find(7, 'Vymyšlená kniha', 'Jan Novák', []);

	Assert::same([
		[CoverOrigin::Google, 'https://g/large1', 'vol1', Isbn1, 2020],
		[CoverOrigin::Dobrovsky, 'https://d/2', null, Isbn2, 2014],
		[CoverOrigin::Martinus, 'https://m/2', null, Isbn2, 2014],
		[CoverOrigin::OpenLibrary, 'https://o/2', null, Isbn2, 2014],
		[CoverOrigin::Dobrovsky, 'https://d/1', null, Isbn1, 2020],
		[CoverOrigin::OpenLibrary, 'https://o/1', null, Isbn1, 2020],
	], summary($found));
	Assert::same([['Vymyšlená kniha', 'Jan Novák']], $catalog->searches);
	Assert::match('%h%.png', $found[0]->filePath);
});

test('large google cover preferred over thumbnail', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Vymyšlená kniha', [], 2020, 'https://g/thumb1')], ['vol1' => 'https://g/missing']);
	[$finder] = finder($catalog, new FakeLibrary, server(['https://g/thumb1']));
	Assert::same([[CoverOrigin::Google, 'https://g/thumb1', 'vol1', null, 2020]], summary($finder->find(7, 'Vymyšlená kniha', null, [])));
});

test('current google volume kept even when search misses it', function (): void {
	$catalog = new FakeCatalog;
	[$finder] = finder($catalog, new FakeLibrary, server(['https://g/thumbX']));
	$current = [new CoverCandidate(1, 7, 'https://g/thumbX', 'volX', 2001, 0)];
	Assert::same([[CoverOrigin::Google, 'https://g/thumbX', 'volX', null, 2001]], summary($finder->find(7, 'Vymyšlená kniha', null, $current)));
	Assert::same(['volX'], $catalog->largeCoverRequests);
});

test('stops at eight', function (): void {
	$hits = [];
	$urls = [];
	foreach ([1, 2, 3] as $i) {
		$hits[] = new CatalogHit("vol$i", 'Vymyšlená kniha', [], null, "https://g/$i");
		$urls[] = "https://g/$i";
	}

	$lookups = [];
	foreach ([CoverOrigin::Dobrovsky, CoverOrigin::Martinus, CoverOrigin::OpenLibrary] as $origin) {
		$map = [];
		foreach ([Isbn1, Isbn2, Isbn3] as $isbn) {
			$map[$isbn] = "https://{$origin->value}/$isbn";
			$urls[] = $map[$isbn];
		}

		$lookups[] = new FakeIsbnLookup($origin, $map);
	}

	[$finder] = finder(new FakeCatalog($hits), new FakeLibrary([new Edition(Isbn1, null), new Edition(Isbn2, null), new Edition(Isbn3, null)]), server($urls), $lookups);
	Assert::count(8, $finder->find(7, 'Vymyšlená kniha', null, []));
});

test('duplicate image stored once', function (): void {
	$same = FakeImageServer::cover('same');
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1']), new FakeIsbnLookup(CoverOrigin::Martinus, [Isbn1 => 'https://m/1'])];
	[$finder] = finder(new FakeCatalog, new FakeLibrary([new Edition(Isbn1, null)]), new FakeImageServer(['https://d/1' => $same, 'https://m/1' => $same]), $lookups);
	Assert::same([[CoverOrigin::Dobrovsky, 'https://d/1', null, Isbn1, null]], summary($finder->find(7, 'Vymyšlená kniha', null, [])));
});

test('failing source is logged and skipped', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Vymyšlená kniha', [], null, 'https://g/thumb1')]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, new CoverLookupFailed('Dobrovský: HTTP 503'))];
	[$finder, $logger] = finder($catalog, new FakeLibrary(new CoverLookupFailed('knihovny.cz: HTTP 500')), server(['https://g/thumb1']), $lookups);
	Assert::same([[CoverOrigin::Google, 'https://g/thumb1', 'vol1', null, null]], summary($finder->find(7, 'Vymyšlená kniha', null, [])));
	Assert::count(1, $logger->problems());
	Assert::contains('Obálky pro knihu 7: knihovny.cz: HTTP 500', $logger->problems()[0]);
});

test('nothing found gives empty list', function (): void {
	[$finder] = finder(new FakeCatalog, new FakeLibrary, new FakeImageServer);
	Assert::same([], $finder->find(7, 'Vymyšlená kniha', null, []));
});

test('isbns only from google hits with the same title', function (): void {
	$catalog = new FakeCatalog([
		new CatalogHit('vol1', 'Vymyšlená kniha: román', [], 2020, null, [Isbn1]),
		new CatalogHit('vol2', 'Vymyšlená kniha 2', [], 2022, null, [Isbn2]),
	]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1', Isbn2 => 'https://d/2'])];
	[$finder] = finder($catalog, new FakeLibrary, server(['https://d/1', 'https://d/2']), $lookups);
	Assert::same([[CoverOrigin::Dobrovsky, 'https://d/1', null, Isbn1, 2020]], summary($finder->find(7, 'Vymyšlená kniha', null, [])));
	Assert::same([Isbn1], $lookups[0]->requests);
});

test('search without author keeps only matching titles', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Tichá voda: o lásce a manželství', [], 2020, 'https://g/1', [Isbn1])]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1'])];
	[$finder] = finder($catalog, new FakeLibrary, server(['https://g/1', 'https://d/1']), $lookups);
	Assert::same([], $finder->find(7, 'Manželství', null, []));
	Assert::same([], $lookups[0]->requests);
});

test('shorter catalog title gives its isbn', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Zbav se toho', ['Eva Kos'], 2020, null, [Isbn1])]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1'])];
	[$finder] = finder($catalog, new FakeLibrary, server(['https://d/1']), $lookups);
	Assert::same([[CoverOrigin::Dobrovsky, 'https://d/1', null, Isbn1, 2020]], summary($finder->find(7, 'Zbav se toho, uteč a začni znovu', 'Eva Kos', [])));
});

test('title only fallback accepts a similar author', function (): void {
	$catalog = new FakeCatalog([], [], ['Vymyšlená kniha|' => [
		new CatalogHit('vol1', 'Vymyšlená kniha', ['Karla Fílová'], 2021, 'https://g/1', [Isbn1]),
		new CatalogHit('vol2', 'Vymyšlená kniha', ['Petr Jiný'], 2022, 'https://g/2', [Isbn2]),
	]]);
	[$finder] = finder($catalog, new FakeLibrary, server(['https://g/1', 'https://g/2']), []);
	Assert::same([[CoverOrigin::Google, 'https://g/1', 'vol1', Isbn1, 2021]], summary($finder->find(7, 'Vymyšlená kniha', 'Karla Fialová', [])));
	Assert::same([['Vymyšlená kniha', 'Karla Fialová'], ['Vymyšlená kniha', null]], $catalog->searches);
});

test('main part of the title searched when the full title finds nothing', function (): void {
	$catalog = new FakeCatalog([], [], ['Udělej to jinak|' => [new CatalogHit('vol1', 'Udělej to jinak. A ještě ... jinak!', ['Lea Kos'], 2021, null, [Isbn1])]]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1'])];
	[$finder] = finder($catalog, new FakeLibrary, server(['https://d/1']), $lookups);
	Assert::same([[CoverOrigin::Dobrovsky, 'https://d/1', null, Isbn1, 2021]], summary($finder->find(7, 'Udělej to jinak. A ještě jinak.', null, [])));
	Assert::same([['Udělej to jinak. A ještě jinak.', null], ['Udělej to jinak', null]], $catalog->searches);
});

test('single word title without author is not guessed', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Ticho', ['Eva Kos'], 2020, 'https://g/1', [Isbn1])]);
	$library = new FakeLibrary([new Edition(Isbn2, 2025)]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn2 => 'https://d/2'])];
	[$finder] = finder($catalog, $library, server(['https://g/1', 'https://d/2']), $lookups);
	Assert::same([], $finder->find(7, 'Ticho', null, []));
	Assert::same([], $lookups[0]->requests);
});

test('search summary is logged', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Vymyšlená kniha', ['Jan Novák'], 2020, 'https://g/thumb1', [Isbn1])]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1'])];
	[$finder, $logger] = finder($catalog, new FakeLibrary, server(['https://g/thumb1', 'https://d/1']), $lookups);
	$finder->find(7, 'Vymyšlená kniha', 'Jan Novák', []);
	Assert::same(['info: Obálky pro knihu 7: výsledky Google 1, ISBN 9788000000008, nalezeno google 1, dobrovsky 1.'], $logger->lines);
});

test('fallback search and empty result are logged', function (): void {
	[$finder, $logger] = finder(new FakeCatalog, new FakeLibrary, new FakeImageServer, []);
	$finder->find(7, 'Vymyšlená kniha', 'Jan Novák', []);
	Assert::same(['info: Obálky pro knihu 7: výsledky Google 0 bez autora, ISBN žádné, nalezeno nic.'], $logger->lines);
});

test('exact title wins over a longer one by the same author', function (): void {
	$catalog = new FakeCatalog([
		new CatalogHit('vol1', 'Vymyšlená kniha v praxi', ['Jan Novák'], 2021, 'https://g/1', [Isbn1]),
		new CatalogHit('vol2', 'Vymyšlená kniha', ['Jan Novák'], 2020, 'https://g/2', [Isbn2]),
	]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1', Isbn2 => 'https://d/2'])];
	[$finder] = finder($catalog, new FakeLibrary, server(['https://g/1', 'https://g/2', 'https://d/1', 'https://d/2']), $lookups);
	Assert::same([[CoverOrigin::Google, 'https://g/2', 'vol2', Isbn2, 2020], [CoverOrigin::Dobrovsky, 'https://d/2', null, Isbn2, 2020]], summary($finder->find(7, 'Vymyšlená kniha', 'Jan Novák', [])));
});

test('longer catalog title is used when nothing closer exists', function (): void {
	$catalog = new FakeCatalog([new CatalogHit('vol1', 'Vymyšlená kniha jsi ty', ['Jan Novák'], 2021, 'https://g/1', [Isbn1])]);
	$lookups = [new FakeIsbnLookup(CoverOrigin::Dobrovsky, [Isbn1 => 'https://d/1'])];
	[$finder] = finder($catalog, new FakeLibrary, server(['https://g/1', 'https://d/1']), $lookups);
	Assert::same([[CoverOrigin::Google, 'https://g/1', 'vol1', Isbn1, 2021], [CoverOrigin::Dobrovsky, 'https://d/1', null, Isbn1, 2021]], summary($finder->find(7, 'Vymyšlená kniha', 'Jan Novák', [])));
});
