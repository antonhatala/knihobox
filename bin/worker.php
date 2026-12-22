<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Enrichment\Worker;
use App\Wish\ReservationService;

require __DIR__ . '/../vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$once = is_array($arguments) && in_array('--once', $arguments, true);
$container = Bootstrap::boot()->createContainer();
$container->getByType(Tracy\ILogger::class)->log('Worker spuštěn.', Tracy\ILogger::INFO);
$container->getByType(ReservationService::class)->purgeExpired();
$worker = $container->getByType(Worker::class);
$started = time();

do {
	$processed = $worker->runOnce();
	if ($once) {
		fwrite(STDOUT, "Zpracováno: {$processed}\n");
		break;
	}

	sleep(3);
} while (time() - $started < 15 * 60);
