<?php

declare(strict_types=1);

use App\Import\ImportRow;
use App\Import\ImportTable;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('control table', function (): void {
	$rows = [
		new ImportRow(2025, 1, 'Sněhulák', 'Jo Nesbø', 'Detektivka a thriller', 'detektivky a thrillery', true, [['url' => 'https://books.google.com/x', 'volumeId' => 'x', 'publishedYear' => 2010]], 'Snehulak', 'Jo Nesbo', null),
		new ImportRow(2024, 2, 'Kniha | s rourou', null, null, null, false, [], 'Kniha | s rourou', null, 'Nejde přečíst.'),
	];
	$table = ImportTable::render('Anton', $rows);
	Assert::contains('# Kontrola importu: Anton', $table);
	Assert::contains('| 2025 | 1 | Sněhulák | Jo Nesbø | Detektivka a thriller | [obálka](https://books.google.com/x) | ano | Snehulak, Jo Nesbo |  |', $table);
	Assert::contains('| 2024 | 2 | Kniha \| s rourou |  |  |  |  |  | Nejde přečíst. |', $table);
});
