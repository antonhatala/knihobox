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

test('catalog title is close enough without author', function (): void {
	Assert::true(Titles::rank('Vymyšlená kniha: román', 'Vymyšlená kniha') >= Titles::Shorter);
	Assert::true(Titles::rank('VYMYŠLENÁ KNIHA. JAK TO BYLO', 'Vymyšlená kniha') >= Titles::Shorter);
	Assert::true(Titles::rank('Udělej to jinak. A ještě ... jinak!', 'Udělej to jinak. A ještě jinak.') >= Titles::Shorter);
	Assert::true(Titles::rank('Zbav se toho', 'Zbav se toho, uteč a začni znovu') >= Titles::Shorter);
	Assert::false(Titles::rank('Vymyšlená kniha 2', 'Vymyšlená kniha') >= Titles::Shorter);
	Assert::false(Titles::rank('Tichá voda: o lásce a manželství', 'Manželství') >= Titles::Shorter);
	Assert::false(Titles::rank('Ticho', 'Ticho před bouří') >= Titles::Shorter);
	Assert::false(Titles::rank('', 'Kniha') >= Titles::Shorter);
});

test('rank of a catalog title', function (): void {
	Assert::same(Titles::Exact, Titles::rank('Vymyšlená kniha: román', 'Vymyšlená kniha'));
	Assert::same(Titles::Shorter, Titles::rank('Zbav se toho', 'Zbav se toho, uteč a začni znovu'));
	Assert::same(Titles::Longer, Titles::rank('Vymyšlená kniha jsi ty', 'Vymyšlená kniha'));
	Assert::same(Titles::Other, Titles::rank('Ty jsi vymyšlená kniha', 'Vymyšlená kniha'));
	Assert::same(Titles::Other, Titles::rank('', 'Vymyšlená kniha'));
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
