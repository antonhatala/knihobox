<?php

declare(strict_types=1);

use App\Book\BookRepository;
use App\Cover\CoverCandidateRepository;
use App\Cover\CoverOrigin;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

test('files by ids skips remote candidates', function (): void {
	$db = TestDatabase::create();
	$covers = new CoverCandidateRepository($db);
	$id = Fixtures::readBook(new BookRepository($db, new FakeClock));
	$saved = $covers->replace($id, [
		['url' => 'https://g/1', 'volumeId' => 'vol1', 'publishedYear' => null],
		['url' => 'https://d/1', 'volumeId' => null, 'publishedYear' => 2014, 'source' => CoverOrigin::Dobrovsky, 'isbn' => '9788000000008', 'filePath' => str_repeat('a', 32) . '.jpg'],
	]);
	Assert::same(CoverOrigin::Google, $saved[0]->source);
	Assert::null($saved[0]->filePath);
	Assert::same(CoverOrigin::Dobrovsky, $saved[1]->source);
	Assert::same([$saved[1]->id => str_repeat('a', 32) . '.jpg'], $covers->filesByIds([$saved[0]->id, $saved[1]->id]));
	Assert::same([], $covers->filesByIds([]));
});
