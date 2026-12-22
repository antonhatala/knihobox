<?php

declare(strict_types=1);

use App\Cover\Authors;
use App\Cover\Titles;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('main part of a title', function (): void {
	Assert::same('Vymyšlená kniha', Titles::main('Vymyšlená kniha: román'));
	Assert::same('Udělej to jinak', Titles::main('Udělej to jinak. A ještě jinak.'));
	Assert::same('Dr. Novák a pan Kos', Titles::main('Dr. Novák a pan Kos'));
	Assert::same('Kniha', Titles::main('Kniha'));
});

test('catalog title matches the wanted title', function (): void {
	Assert::true(Titles::matches('Vymyšlená kniha: román', 'Vymyšlená kniha'));
	Assert::true(Titles::matches('VYMYŠLENÁ KNIHA. JAK TO BYLO', 'Vymyšlená kniha'));
	Assert::true(Titles::matches('Udělej to jinak. A ještě ... jinak!', 'Udělej to jinak. A ještě jinak.'));
	Assert::true(Titles::matches('Zbav se toho', 'Zbav se toho, uteč a začni znovu'));
	Assert::false(Titles::matches('Vymyšlená kniha 2', 'Vymyšlená kniha'));
	Assert::false(Titles::matches('Tichá voda: o lásce a manželství', 'Manželství'));
	Assert::false(Titles::matches('Ticho', 'Ticho před bouří'));
	Assert::false(Titles::matches('', 'Kniha'));
});

test('authors resemble despite czech surname forms and typos', function (): void {
	Assert::true(Authors::resemble(['Eva Kainová'], 'Eva Kainová'));
	Assert::true(Authors::resemble(['Jiří Kos', 'Eva Kain'], 'Eva Kainová'));
	Assert::true(Authors::resemble(['EVA KAINOVA.'], 'Eva Kainová'));
	Assert::true(Authors::resemble(['Karla Fílová'], 'Karla Fialová'));
	Assert::false(Authors::resemble(['Michal Kos'], 'Fosilie'));
	Assert::false(Authors::resemble(['Jan Novák'], 'Eva Svobodová'));
	Assert::false(Authors::resemble([], 'Eva Svobodová'));
});

test('surname and its form without the feminine suffix', function (): void {
	Assert::same('Kainová', Authors::surname('Eva Kainová, Jan Kos'));
	Assert::same('Kain', Authors::withoutFeminineSuffix('Kainová'));
	Assert::null(Authors::withoutFeminineSuffix('Novák'));
	Assert::null(Authors::surname(' '));
	Assert::null(Authors::surname(null));
});
