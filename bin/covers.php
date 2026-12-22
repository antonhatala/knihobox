<?php

declare(strict_types=1);

use App\Book\BookRepository;
use App\Book\CoverSource;
use App\Bootstrap;
use App\Cover\CoverRefresher;

require __DIR__ . '/../vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$arguments = is_array($arguments) ? array_filter($arguments, is_string(...)) : [];
$all = in_array('--all', $arguments, true);
$limit = null;
foreach ($arguments as $argument) {
	if (preg_match('/^--limit=(\d+)$/D', $argument, $m) === 1) {
		$limit = (int) $m[1];
	}
}

$container = Bootstrap::boot()->createContainer();
$books = $container->getByType(BookRepository::class);
$refresher = $container->getByType(CoverRefresher::class);
$ids = $books->idsNeedingCovers($all);
if ($limit !== null) {
	$ids = array_slice($ids, 0, $limit);
}

$counts = [];
foreach ($ids as $index => $id) {
	if ($index > 0) {
		sleep(1);
	}

	try {
		$origin = $refresher->refresh($id);
		$label = $origin !== null ? $origin->value : ($books->get($id)->coverSource === CoverSource::Photo ? 'fotka' : 'bez obálky');
	} catch (Throwable $e) {
		$label = 'chyba ' . $e::class;
	}

	$counts[$label] = ($counts[$label] ?? 0) + 1;
	fwrite(STDOUT, "#{$id} {$label}\n");
}

$total = count($ids);
$percent = static fn(int $count): int => $total > 0 ? (int) round($count / $total * 100) : 0;
arsort($counts);
fwrite(STDOUT, "\nKnih: {$total}\n");
foreach ($counts as $label => $count) {
	fwrite(STDOUT, sprintf("%s: %d (%d %%)\n", $label, $count, $percent($count)));
}

$withCover = array_sum(array_filter($counts, static fn(string $label): bool => $label !== 'bez obálky' && !str_starts_with($label, 'chyba'), ARRAY_FILTER_USE_KEY));
fwrite(STDOUT, sprintf("S obálkou: %d (%d %%)\n", $withCover, $percent($withCover)));
