<?php

declare(strict_types=1);

use App\Wish\ReservationRateLimit;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

test('rate limit', function (): void {
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$limit = new ReservationRateLimit($db, $clock);
	for ($i = 0; $i < 20; $i++) {
		Assert::true($limit->allow('203.0.113.7'));
	}

	Assert::false($limit->allow('203.0.113.7'));
	Assert::true($limit->allow('198.51.100.1'));
	$clock->advance('+1 hour +1 second');
	Assert::true($limit->allow('203.0.113.7'));
	Assert::same(0, $db->fetchField("SELECT COUNT(*) FROM reservation_attempt WHERE ip_hash = ?", ['203.0.113.7']));
});

test('client ip comes from the first forwarded entry', function (): void {
	Assert::same('203.0.113.7', ReservationRateLimit::clientIp('203.0.113.7, 10.0.0.1', '10.0.0.2'));
	Assert::same('10.0.0.2', ReservationRateLimit::clientIp(null, '10.0.0.2'));
	Assert::same('10.0.0.2', ReservationRateLimit::clientIp('  ', '10.0.0.2'));
	Assert::same('unknown', ReservationRateLimit::clientIp(null, null));
});
