<?php

declare(strict_types=1);

use Nette\Neon\Neon;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

/** @return array{http: array{headers: array<string, string>, cookieSecure: bool}, session: array{expiration: string}, security: array{authentication: array{expiration: string}}} */
function config(): array
{
	/** @var array{http: array{headers: array<string, string>, cookieSecure: bool}, session: array{expiration: string}, security: array{authentication: array{expiration: string}}} $config */
	$config = Neon::decodeFile(__DIR__ . '/../../config/config.neon');

	return $config;
}

test('csp allows Google Books covers and only own scripts', function (): void {
	$config = config();
	$csp = $config['http']['headers']['Content-Security-Policy'];
	Assert::contains("img-src 'self' data: blob: https://books.google.com https://books.googleusercontent.com", $csp);
	Assert::contains("script-src 'self';", $csp);
	Assert::true($config['http']['cookieSecure']);
});

test('sessions and logins last ninety days', function (): void {
	$config = config();
	Assert::same('90 days', $config['session']['expiration']);
	Assert::same('90 days', $config['security']['authentication']['expiration']);
});
