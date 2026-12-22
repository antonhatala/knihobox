<?php

declare(strict_types=1);

use App\Security\SharedPasswordAuthenticator;
use Nette\Security\AuthenticationException;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$hash = password_hash('tajne', PASSWORD_DEFAULT);

test('correct password returns household identity', function () use ($hash): void {
	$identity = (new SharedPasswordAuthenticator($hash))->authenticate('', 'tajne');
	Assert::same(SharedPasswordAuthenticator::HouseholdId, $identity->getId());
	Assert::same('household', SharedPasswordAuthenticator::HouseholdId);
});

test('wrong password is rejected', function () use ($hash): void {
	Assert::exception(
		static fn() => (new SharedPasswordAuthenticator($hash))->authenticate('', 'spatne'),
		AuthenticationException::class,
		'Špatné heslo',
	);
});

test('empty hash rejects everything', function (): void {
	Assert::exception(static fn() => (new SharedPasswordAuthenticator(''))->authenticate('', ''), AuthenticationException::class);
});
