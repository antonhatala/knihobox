<?php

declare(strict_types=1);

use App\Cover\PhotoRejected;
use App\Cover\PhotoStorage;
use App\Profile\Profile;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{PhotoStorage, string, \App\Database\Db} */
function storage(): array
{
	$dir = sys_get_temp_dir() . '/knihobox-photos-' . bin2hex(random_bytes(4));
	$db = TestDatabase::create();

	return [new PhotoStorage($dir, $db, new FakeClock('2026-12-22T12:00:00+01:00')), $dir, $db];
}

test('stores jpeg', function (): void {
	[$storage] = storage();
	$path = $storage->store(Profile::Anton, __DIR__ . '/../fixtures/cover.jpg');
	Assert::match('~^anton/[0-9a-f]{32}\.jpg$~', $path);
	Assert::true(is_file($storage->absolutePath($path)));
	Assert::same(filesize(__DIR__ . '/../fixtures/cover.jpg'), filesize($storage->absolutePath($path)));
	Assert::true(is_file(__DIR__ . '/../fixtures/cover.jpg'));
});

test('rejects pdf', function (): void {
	[$storage] = storage();
	Assert::exception(
		static fn() => $storage->store(Profile::Anna, __DIR__ . '/../fixtures/not-a-photo.pdf'),
		PhotoRejected::class,
		'Fotku nejde nahrát.',
	);
});

test('rejects oversize', function (): void {
	[$storage, $dir] = storage();
	$big = $dir . '-big.jpg';
	$fixture = (string) file_get_contents(__DIR__ . '/../fixtures/cover.jpg');
	file_put_contents($big, $fixture . str_repeat("\0", 11 * 1024 * 1024));
	Assert::exception(static fn() => $storage->store(Profile::Anton, $big), PhotoRejected::class, 'Fotku nejde nahrát.');
	unlink($big);
});

test('rejects missing file', function (): void {
	[$storage] = storage();
	Assert::exception(static fn() => $storage->store(Profile::Anton, '/nonexistent/x.jpg'), PhotoRejected::class);
});

test('delete records tombstone', function (): void {
	[$storage, , $db] = storage();
	$path = $storage->store(Profile::Anton, __DIR__ . '/../fixtures/cover.jpg');
	$absolute = $storage->absolutePath($path);
	$storage->delete($path);
	Assert::false(is_file($absolute));
	Assert::same(['path' => $path, 'deleted_at' => (new DateTimeImmutable('2026-12-22T12:00:00+01:00'))->getTimestamp()], $db->fetch('SELECT path, deleted_at FROM photo_deleted'));
	$storage->delete($path);
	Assert::same(1, $db->fetchField('SELECT COUNT(*) FROM photo_deleted'));
});

test('absolute path rejects traversal', function (): void {
	[$storage] = storage();
	foreach (['../x', 'anton/../../etc/passwd', '/etc/passwd', 'anton/abc.jpg', 'eve/' . str_repeat('a', 32) . '.jpg', 'anton/' . str_repeat('a', 32) . '.php'] as $bad) {
		Assert::exception(static fn() => $storage->absolutePath($bad), InvalidArgumentException::class);
	}
	Assert::true(str_ends_with($storage->absolutePath('anna/' . str_repeat('b', 32) . '.webp'), '/anna/' . str_repeat('b', 32) . '.webp'));
});
