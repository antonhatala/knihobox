<?php

declare(strict_types=1);

use App\Cover\CoverFiles;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;
use Tests\Helpers\FakeHttpClient;
use Tests\Helpers\Images;

require __DIR__ . '/../bootstrap.php';

function coverDir(): string
{
	$dir = sys_get_temp_dir() . '/knihobox-covers-' . bin2hex(random_bytes(6));
	mkdir($dir);

	return $dir;
}

function image(string $body): Response
{
	return new Response(200, ['Content-Type' => 'image/png'], $body);
}

test('stores valid cover by content hash', function (): void {
	$dir = coverDir();
	$body = Images::png(300, 450, 'a');
	$http = new FakeHttpClient([image($body), image($body)]);
	$files = new CoverFiles($dir, $http);
	$path = $files->store('https://example.com/a.png') ?? throw new LogicException('not stored');
	Assert::same(substr(hash('sha256', $body), 0, 32) . '.png', $path);
	Assert::true($files->exists($path));
	Assert::same($body, file_get_contents($files->absolutePath($path)));
	Assert::same('image/png', $files->contentType($path));
	Assert::same($path, $files->store('https://example.com/b.png'));
	Assert::same('Knihobox/1.0', $http->requests[0]->getHeaderLine('User-Agent'));
});

test('follows https redirects', function (): void {
	$redirect = static fn(string $to) => new Response(302, ['Location' => $to]);
	$http = new FakeHttpClient([$redirect('https://example.com/b'), $redirect('/c'), image(Images::png(300, 450))]);
	Assert::notNull((new CoverFiles(coverDir(), $http))->store('https://example.com/a'));
	Assert::same('https://example.com/c', (string) $http->requests[2]->getUri());

	$many = new FakeHttpClient([$redirect('https://example.com/1'), $redirect('https://example.com/2'), $redirect('https://example.com/3'), $redirect('https://example.com/4')]);
	Assert::null((new CoverFiles(coverDir(), $many))->store('https://example.com/a'));

	$plain = new FakeHttpClient([$redirect('http://example.com/b')]);
	Assert::null((new CoverFiles(coverDir(), $plain))->store('https://example.com/a'));
	Assert::count(1, $plain->requests);
});

test('rejects non https url', function (): void {
	$http = new FakeHttpClient([]);
	Assert::null((new CoverFiles(coverDir(), $http))->store('http://example.com/a.png'));
	Assert::count(0, $http->requests);
});

test('html with status 200 rejected', function (): void {
	Assert::null((new CoverFiles(coverDir(), new FakeHttpClient([new Response(200, [], '<!DOCTYPE html><html><body>Nic</body></html>')])))->store('https://example.com/a'));
});

test('oversized body rejected', function (): void {
	$declared = new Response(200, ['Content-Length' => (string) (CoverFiles::MaxBytes + 1)], Images::png(300, 450));
	Assert::null((new CoverFiles(coverDir(), new FakeHttpClient([$declared])))->store('https://example.com/a'));
	$big = image(Images::png(300, 450, str_repeat('x', CoverFiles::MaxBytes)));
	Assert::null((new CoverFiles(coverDir(), new FakeHttpClient([$big])))->store('https://example.com/a'));
});

test('too small or wrong shape rejected', function (): void {
	foreach ([[90, 135], [300, 250], [300, 700]] as [$width, $height]) {
		Assert::null((new CoverFiles(coverDir(), new FakeHttpClient([image(Images::png($width, $height))])))->store('https://example.com/a'), "$width x $height");
	}

	foreach ([[100, 150], [450, 450], [450, 439]] as [$width, $height]) {
		Assert::notNull((new CoverFiles(coverDir(), new FakeHttpClient([image(Images::png($width, $height))])))->store('https://example.com/a'), "$width x $height");
	}
});

test('known placeholders rejected', function (): void {
	$body = Images::png(300, 450, 'placeholder');
	Assert::null((new CoverFiles(coverDir(), new FakeHttpClient([image($body)]), [md5($body)]))->store('https://example.com/a'));
	Assert::contains('0de4383ebad0adad5eeb8975cd796657', CoverFiles::Placeholders);
	Assert::contains('a64fa89d7ebc97075c1d363fc5fea71f', CoverFiles::Placeholders);
	Assert::contains('2d08f1918bbe640c1e72976045429f1a', CoverFiles::Placeholders);
});

test('non 200 rejected', function (): void {
	Assert::null((new CoverFiles(coverDir(), new FakeHttpClient([404])))->store('https://example.com/a'));
	$network = new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', 'https://example.com'));
	Assert::null((new CoverFiles(coverDir(), new FakeHttpClient([$network])))->store('https://example.com/a'));
});

test('paths are validated', function (): void {
	$files = new CoverFiles(coverDir(), new FakeHttpClient([]));
	Assert::exception(static fn() => $files->absolutePath('../knihobox.db'), InvalidArgumentException::class);
	Assert::false($files->exists('../knihobox.db'));
	Assert::false($files->exists(str_repeat('a', 32) . '.png'));
});
