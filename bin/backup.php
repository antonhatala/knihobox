<?php

declare(strict_types=1);

use App\Backup\BackupRunner;
use App\Bootstrap;
use Tracy\ILogger;

require __DIR__ . '/../vendor/autoload.php';

$container = Bootstrap::boot()->createContainer();

try {
	$report = $container->getByType(BackupRunner::class)->run();
	fwrite(STDOUT, sprintf(
		"Záloha hotová. Nové fotky: %d. Smazané staré kopie databáze: %d. Smazané fotky: %d.\n",
		$report->photosUploaded,
		$report->dbPruned,
		$report->photosPruned,
	));
	exit(0);
} catch (Throwable $e) {
	$container->getByType(ILogger::class)->log(sprintf('Záloha selhala: %s: %s', $e::class, $e->getMessage()), ILogger::ERROR);
	fwrite(STDERR, 'Záloha selhala: ' . $e->getMessage() . "\n");
	exit(1);
}
