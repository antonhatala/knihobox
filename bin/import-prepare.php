<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Import\ImportListParser;
use App\Import\ImportPreparer;
use App\Import\ImportRow;
use App\Import\ImportTable;
use App\Profile\Profile;

require __DIR__ . '/../vendor/autoload.php';

$arguments = is_array($_SERVER['argv'] ?? null) ? array_values(array_filter($_SERVER['argv'], is_string(...))) : [];
$dryRun = in_array('--dry-run', $arguments, true);
$arguments = array_values(array_filter($arguments, static fn(string $argument): bool => $argument !== '--dry-run'));
[, $profileArg, $listFile, $outputDir] = $arguments + [null, '', '', ''];

$profile = Profile::tryFrom($profileArg);
if ($profile === null || !is_file($listFile) || (!$dryRun && $outputDir === '')) {
	fwrite(STDERR, "Použití: php bin/import-prepare.php <anton|anna> <seznam.md> <výstupní-adresář> [--dry-run]\n");
	exit(2);
}

$books = (new ImportListParser)->parse((string) file_get_contents($listFile));
if ($dryRun) {
	$years = [];
	foreach ($books as $book) {
		$years[$book->year] = ($years[$book->year] ?? 0) + 1;
	}

	krsort($years);
	foreach ($years as $year => $count) {
		fwrite(STDOUT, "{$year}: {$count}\n");
	}

	$unfinished = count(array_filter($books, static fn($book): bool => $book->unfinished));
	$withAuthor = count(array_filter($books, static fn($book): bool => $book->author !== null));
	fwrite(STDOUT, sprintf("Celkem %d, nedočtené %d, s autorem %d.\n", count($books), $unfinished, $withAuthor));
	exit(0);
}

$repoRoot = (string) realpath(__DIR__ . '/..');
$existing = $outputDir;
while (!file_exists($existing) && dirname($existing) !== $existing) {
	$existing = dirname($existing);
}

$existingReal = (string) realpath($existing);
if ($existingReal === $repoRoot || str_starts_with($existingReal . '/', $repoRoot . '/')) {
	fwrite(STDERR, "Výstup s osobními daty nesmí být uvnitř repozitáře.\n");
	exit(1);
}

if (!is_dir($outputDir) && !mkdir($outputDir, 0700, true)) {
	fwrite(STDERR, "Výstupní adresář nejde vytvořit.\n");
	exit(1);
}

$outputReal = (string) realpath($outputDir);

$jsonFile = $outputReal . '/' . $profile->value . '.json';
$done = [];
if (is_file($jsonFile)) {
	$previous = json_decode((string) file_get_contents($jsonFile), true);
	$previousBooks = is_array($previous) && is_array($previous['books'] ?? null) ? $previous['books'] : [];
	foreach ($previousBooks as $item) {
		if (is_array($item)) {
			$row = ImportRow::fromArray($item);
			if ($row->error === null) {
				$done[$row->year . '|' . $row->position . '|' . $row->listedTitle] = $row;
			}
		}
	}
}

$preparer = Bootstrap::boot()->createContainer()->getByType(ImportPreparer::class);
$rows = [];
$total = count($books);
foreach ($books as $index => $book) {
	$key = $book->year . '|' . $book->position . '|' . $book->title;
	$row = $done[$key] ?? $preparer->prepareOne($book);
	$rows[] = $row;
	fwrite(STDOUT, sprintf("[%d/%d] %d %s%s\n", $index + 1, $total, $book->year, $row->title, $row->error !== null ? ' (chyba)' : ''));
	file_put_contents($jsonFile, json_encode(['profile' => $profile->value, 'books' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
}

file_put_contents($outputReal . '/' . $profile->value . '.md', ImportTable::render($profile->label(), $rows));
$errors = count(array_filter($rows, static fn(ImportRow $row): bool => $row->error !== null));
fwrite(STDOUT, sprintf("Hotovo: %d knih, chyby %d. Výstup: %s.json a %s.md\n", count($rows), $errors, $profile->value, $profile->value));
exit($errors > 0 ? 1 : 0);
