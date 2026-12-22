<?php

declare(strict_types=1);

use App\Support\Similarity;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('same name tolerates diacritics and small typos', function (): void {
	Assert::true(Similarity::sameName('Jo Nesbo', 'Jo Nesbø'));
	Assert::true(Similarity::sameName('Zdenek Jirotka', 'Zdeněk Jirotka'));
	Assert::true(Similarity::sameName('Antoine de Saint-Exupery', 'Antoine de Saint Exupéry'));
	Assert::true(Similarity::sameName('Haruki Murakmi', 'Haruki Murakami'));
});

test('different names do not match', function (): void {
	Assert::false(Similarity::sameName('Cal Newport', 'Kim Scottová'));
	Assert::false(Similarity::sameName('Jan Novák', 'Petra Nováková'));
	Assert::false(Similarity::sameName('', 'Kdokoli'));
});
