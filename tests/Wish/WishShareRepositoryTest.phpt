<?php

declare(strict_types=1);

use App\Profile\Profile;
use App\Wish\ShareToken;
use App\Wish\WishShareRepository;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

function shares(): WishShareRepository
{
	return new WishShareRepository(TestDatabase::create(), new FakeClock);
}

test('active token is stable', function (): void {
	$shares = shares();
	$token = $shares->activeToken(Profile::Anton);
	Assert::same($token, $shares->activeToken(Profile::Anton));
	Assert::notSame($token, $shares->activeToken(Profile::Anna));
	Assert::same(Profile::Anton, $shares->profileForToken($token));
});

test('rotate invalidates old', function (): void {
	$shares = shares();
	$old = $shares->activeToken(Profile::Anton);
	$new = $shares->rotate(Profile::Anton);
	Assert::notSame($old, $new);
	Assert::null($shares->profileForToken($old));
	Assert::same(Profile::Anton, $shares->profileForToken($new));
	Assert::same($new, $shares->activeToken(Profile::Anton));
});

test('rotate without previous token', function (): void {
	$shares = shares();
	$token = $shares->rotate(Profile::Anna);
	Assert::same(Profile::Anna, $shares->profileForToken($token));
});

test('token format', function (): void {
	for ($i = 0; $i < 50; $i++) {
		Assert::same(1, preg_match('/^[0-9A-Za-z]{16}$/D', ShareToken::generate()));
	}
});

test('unknown or malformed token', function (): void {
	$shares = shares();
	Assert::null($shares->profileForToken('neexistuje123456'));
	Assert::null($shares->profileForToken(''));
	Assert::null($shares->profileForToken("x' OR '1'='1"));
});
