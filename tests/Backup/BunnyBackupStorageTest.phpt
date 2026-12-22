<?php

declare(strict_types=1);

use App\Backup\BunnyBackupStorage;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;
use Tests\Helpers\FakeHttpClient;

require __DIR__ . '/../bootstrap.php';

function localFile(string $content): string
{
	$path = tempnam(sys_get_temp_dir(), 'kb-backup-');
	file_put_contents((string) $path, $content);

	return (string) $path;
}

test('put sends access key and checksum', function (): void {
	$http = new FakeHttpClient([new Response(201)]);
	$storage = new BunnyBackupStorage($http, 'storage.bunnycdn.com', 'knihobox-zaloha', 'zone-password');
	$storage->put('db/x.db', localFile('obsah zálohy'));
	$request = $http->requests[0];
	Assert::same('PUT', $request->getMethod());
	Assert::same('https://storage.bunnycdn.com/knihobox-zaloha/db/x.db', (string) $request->getUri());
	Assert::same('zone-password', $request->getHeaderLine('AccessKey'));
	Assert::same(strtoupper(hash('sha256', 'obsah zálohy')), $request->getHeaderLine('Checksum'));
	Assert::same('application/octet-stream', $request->getHeaderLine('Content-Type'));
	Assert::same('obsah zálohy', (string) $request->getBody());
});

test('endpoint may contain scheme and trailing slash', function (): void {
	$http = new FakeHttpClient([new Response(201)]);
	(new BunnyBackupStorage($http, 'https://storage.bunnycdn.com/', 'knihobox-zaloha', 'p'))->put('photos/anton/a.jpg', localFile('x'));
	Assert::same('https://storage.bunnycdn.com/knihobox-zaloha/photos/anton/a.jpg', (string) $http->requests[0]->getUri());
});

test('list parses objects', function (): void {
	$http = new FakeHttpClient([new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents(__DIR__ . '/../fixtures/bunny/list.json'))]);
	$files = (new BunnyBackupStorage($http, 'storage.bunnycdn.com', 'knihobox-zaloha', 'p'))->list('db');
	Assert::same('GET', $http->requests[0]->getMethod());
	Assert::same('https://storage.bunnycdn.com/knihobox-zaloha/db/', (string) $http->requests[0]->getUri());
	Assert::count(1, $files);
	Assert::same('knihobox-2026-12-21.db', $files[0]->name);
	Assert::same('2026-12-21T02:30:05+00:00', $files[0]->createdAt->format(DATE_ATOM));
});

test('missing directory lists as empty', function (): void {
	$http = new FakeHttpClient([new Response(404)]);
	Assert::same([], (new BunnyBackupStorage($http, 'storage.bunnycdn.com', 'z', 'p'))->list('photos/anna'));
});

test('delete', function (): void {
	$http = new FakeHttpClient([new Response(200)]);
	(new BunnyBackupStorage($http, 'storage.bunnycdn.com', 'z', 'p'))->delete('db/old.db');
	Assert::same('DELETE', $http->requests[0]->getMethod());
	Assert::same('https://storage.bunnycdn.com/z/db/old.db', (string) $http->requests[0]->getUri());
	Assert::same('p', $http->requests[0]->getHeaderLine('AccessKey'));
});

test('errors never carry the password', function (): void {
	$http = new FakeHttpClient([new Response(401, [], 'Unauthorized')]);
	$e = Assert::exception(
		static fn() => (new BunnyBackupStorage($http, 'storage.bunnycdn.com', 'z', 'tajne-heslo'))->put('db/x.db', localFile('x')),
		RuntimeException::class,
	) ?? throw new LogicException('Výjimka chybí.');
	Assert::notContains('tajne-heslo', $e->getMessage());
	Assert::contains('401', $e->getMessage());
	Assert::null($e->getPrevious());
});

test('unsafe remote path rejected', function (): void {
	$storage = new BunnyBackupStorage(new FakeHttpClient([]), 'storage.bunnycdn.com', 'z', 'p');
	Assert::exception(static fn() => $storage->delete('../jina-zona/x'), InvalidArgumentException::class);
	Assert::exception(static fn() => $storage->delete(''), InvalidArgumentException::class);
	Assert::exception(static fn() => $storage->delete('db/'), InvalidArgumentException::class);
});
