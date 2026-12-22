<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Enrichment\Worker;

require __DIR__ . '/../vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$once = is_array($arguments) && in_array('--once', $arguments, true);
$worker = Bootstrap::boot()->createContainer()->getByType(Worker::class);
$started = time();

do {
	$processed = $worker->runOnce();
	if ($once) {
		fwrite(STDOUT, "Zpracováno: {$processed}\n");
		break;
	}

	sleep(3);
} while (time() - $started < 15 * 60);
