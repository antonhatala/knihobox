<?php

declare(strict_types=1);

use App\Backup\BackupRunner;
use App\Database\Db;
use Tester\Assert;
use Tests\Helpers\FakeBackupStorage;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{BackupRunner, FakeBackupStorage, FakeClock, Db, string} */
function backupWorld(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock('2026-12-22T03:30:00+01:00');
	$storage = new FakeBackupStorage($clock);
	$root = sys_get_temp_dir() . '/kb-backup-' . bin2hex(random_bytes(4));
	mkdir($root . '/var/photos/anton', 0777, true);
	mkdir($root . '/var/photos/anna', 0777, true);
	mkdir($root . '/temp', 0777, true);

	return [new BackupRunner($db, $storage, $clock, $root . '/var', $root . '/temp'), $storage, $clock, $db, $root];
}

test('uploads db snapshot', function (): void {
	[$runner, $storage, , $db, $root] = backupWorld();
	$db->execute("INSERT INTO book (profile, list, title, status, source, cover_source, locked_fields, created_at, updated_at) VALUES ('anton', 'wish', 'Zálohovaná kniha', 'done', 'manual', 'none', '[]', '2026-12-01T10:00:00+01:00', '2026-12-01T10:00:00+01:00')");
	$report = $runner->run();
	Assert::true($report->dbUploaded);
	Assert::true(isset($storage->files['db/knihobox-2026-12-22.db']));
	$copy = $root . '/restored.db';
	file_put_contents($copy, $storage->files['db/knihobox-2026-12-22.db']['content']);
	$statement = (new PDO('sqlite:' . $copy))->query('SELECT title FROM book');
	Assert::type(PDOStatement::class, $statement);
	Assert::same('Zálohovaná kniha', $statement instanceof PDOStatement ? $statement->fetchColumn() : null);
	Assert::same([], glob($root . '/temp/*') ?: []);
});

test('prunes old db copies', function (): void {
	[$runner, $storage] = backupWorld();
	$storage->seed('db/knihobox-2026-11-21.db', '2026-11-21T02:30:00+00:00');
	$storage->seed('db/knihobox-2026-11-23.db', '2026-11-23T02:30:00+00:00');
	$report = $runner->run();
	Assert::same(1, $report->dbPruned);
	Assert::same(['db/knihobox-2026-11-21.db'], $storage->deleted);
	Assert::true(isset($storage->files['db/knihobox-2026-11-23.db']));
});

test('uploads only new photos', function (): void {
	[$runner, $storage, , , $root] = backupWorld();
	$a = str_repeat('a', 32) . '.jpg';
	$b = str_repeat('b', 32) . '.jpg';
	file_put_contents("$root/var/photos/anton/$a", 'fotka a');
	file_put_contents("$root/var/photos/anton/$b", 'fotka b');
	$storage->seed("photos/anton/$a", '2026-12-01T00:00:00+00:00', 'fotka a');
	$report = $runner->run();
	Assert::same(1, $report->photosUploaded);
	Assert::same('fotka b', $storage->files["photos/anton/$b"]['content']);
});

test('deleted photo removed after thirty days', function (): void {
	[$runner, $storage, $clock, $db] = backupWorld();
	$old = 'anton/' . str_repeat('c', 32) . '.jpg';
	$recent = 'anna/' . str_repeat('d', 32) . '.png';
	$storage->seed("photos/$old", '2026-10-01T00:00:00+00:00');
	$storage->seed("photos/$recent", '2026-10-01T00:00:00+00:00');
	$now = $clock->now()->getTimestamp();
	$db->execute('INSERT INTO photo_deleted (path, deleted_at) VALUES (?, ?), (?, ?)', [$old, $now - 31 * 86400, $recent, $now - 29 * 86400]);
	$report = $runner->run();
	Assert::same(1, $report->photosPruned);
	Assert::false(isset($storage->files["photos/$old"]));
	Assert::true(isset($storage->files["photos/$recent"]));
	Assert::same([$recent], array_map(static fn(array $row) => $row['path'], $db->fetchAll('SELECT path FROM photo_deleted')));
});

test('files outside the photo naming scheme are ignored', function (): void {
	[$runner, $storage, , , $root] = backupWorld();
	file_put_contents("$root/var/photos/anton/.DS_Store", 'x');
	file_put_contents("$root/var/photos/anton/poznamka.txt", 'x');
	Assert::same(0, $runner->run()->photosUploaded);
	Assert::same(['db/knihobox-2026-12-22.db'], array_keys($storage->files));
});
