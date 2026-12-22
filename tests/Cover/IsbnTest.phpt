<?php

declare(strict_types=1);

use App\Cover\Isbn;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('isbn 13 with hyphens and suffix', fn() => Assert::same('9788000000008', Isbn::normalize('978-80-0000000-8 (váz.)')));

test('isbn 10 converted', fn() => Assert::same('9788000000008', Isbn::normalize('80-00-00000-8')));

test('isbn 10 with x check digit', fn() => Assert::same('9780804429573', Isbn::normalize('0-8044-2957-X')));

test('wrong check digit rejected', function (): void {
	Assert::null(Isbn::normalize('9788000000009'));
	Assert::null(Isbn::normalize('0-306-40615-X'));
});

test('garbage rejected', function (): void {
	Assert::null(Isbn::normalize('cnb002611199'));
	Assert::null(Isbn::normalize(''));
	Assert::null(Isbn::normalize('1234567890123'));
});
