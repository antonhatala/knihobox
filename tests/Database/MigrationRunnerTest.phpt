<?php

declare(strict_types=1);

use App\Database\MigrationRunner;
use App\Database\PdoSqliteDb;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$dir = sys_get_temp_dir() . '/knihobox-migrations-' . uniqid();
mkdir($dir);
file_put_contents($dir . '/001_first.sql', 'CREATE TABLE widget (id INTEGER PRIMARY KEY);');
file_put_contents($dir . '/002_second.sql', 'ALTER TABLE widget ADD COLUMN name TEXT;');

$db = new PdoSqliteDb((string) tempnam(sys_get_temp_dir(), 'knihobox-test-'));
$runner = new MigrationRunner($db, $dir);

Assert::same(['001_first', '002_second'], $runner->run());
Assert::count(2, $db->fetchAll('SELECT * FROM _migration'));
Assert::same([], $runner->run());

file_put_contents($dir . '/003_broken.sql', "CREATE TABLE gadget (id INTEGER PRIMARY KEY);\nCREATE TABLE gadget (id INTEGER PRIMARY KEY);\n");
Assert::exception(static fn() => $runner->run(), Throwable::class);
Assert::same(0, $db->fetchField("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'gadget'"));
Assert::count(2, $db->fetchAll('SELECT * FROM _migration'));

array_map('unlink', glob($dir . '/*.sql') ?: []);
rmdir($dir);
