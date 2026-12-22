<?php

declare(strict_types=1);

use App\Support\Plural;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('books with number', function (): void {
	Assert::same('0 knih', Plural::books(0));
	Assert::same('1 kniha', Plural::books(1));
	Assert::same('2 knihy', Plural::books(2));
	Assert::same('4 knihy', Plural::books(4));
	Assert::same('5 knih', Plural::books(5));
	Assert::same('11 knih', Plural::books(11));
	Assert::same('22 knih', Plural::books(22));
	Assert::same('25 knih', Plural::books(25));
});

test('books word only', function (): void {
	Assert::same('knih', Plural::booksWord(42));
	Assert::same('kniha', Plural::booksWord(1));
	Assert::same('knihy', Plural::booksWord(3));
});
