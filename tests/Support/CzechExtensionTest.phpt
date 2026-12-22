<?php

declare(strict_types=1);

use App\Book\DatePrecision;
use App\Book\ReadDate;
use App\Latte\CzechExtension;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Tester\Assert;
use Tests\Helpers\FakeClock;

require __DIR__ . '/../bootstrap.php';

test('filters and functions are available in templates', function (): void {
	$latte = new Engine;
	$latte->setLoader(new StringLoader);
	$latte->addExtension(new CzechExtension(new FakeClock('2026-12-22T10:00:00+01:00')));
	$date = ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12);

	Assert::same('7 knih', $latte->renderToString('{$n|books}', ['n' => 7]));
	Assert::same('knihy', $latte->renderToString('{$n|booksWord}', ['n' => 3]));
	Assert::same('12. listopadu 2026', $latte->renderToString('{$d|czechLong}', ['d' => $date]));
	Assert::same('LIS 12', $latte->renderToString('{var $l = timelineLabel($d)}{$l[month]} {$l[day]}', ['d' => $date]));
	Assert::same('Dnes, 22. prosince 2026', $latte->renderToString('{$d|czechFormLabel}', ['d' => ReadDate::fromParts(DatePrecision::Day, 2026, 12, 22)]));
});
