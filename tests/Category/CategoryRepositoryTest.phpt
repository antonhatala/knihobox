<?php

declare(strict_types=1);

use App\Category\Category;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidate;
use App\Cover\CoverCandidateRepository;
use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\NewBook;
use App\Profile\Profile;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

test('find by name ignores case and diacritics', function (): void {
	$repo = new CategoryRepository(TestDatabase::create(), new FakeClock);
	Assert::same('Román', $repo->findByName('román')?->name);
	Assert::same('Román', $repo->findByName('ROMAN')?->name);
	Assert::same('Detektivka a thriller', $repo->findByName('Detektivka a Thriller')?->name);
	Assert::null($repo->findByName('Poezie'));
});

test('all is sorted by Czech collation', function (): void {
	$repo = new CategoryRepository(TestDatabase::create(), new FakeClock);
	$names = array_map(static fn(Category $c): string => $c->name, $repo->all());
	Assert::same('Byznys a vedení', $names[0]);
	Assert::same('Zdraví', $names[11]);
	Assert::same('Životopisy', $names[12]);
});

test('create assigns reserve colors', function (): void {
	$repo = new CategoryRepository(TestDatabase::create(), new FakeClock);
	$first = $repo->create('Poezie', 'poezii');
	$second = $repo->create('Cestopisy', 'cestopisy');
	Assert::same('#577590', $first->color);
	Assert::same('#BC6C25', $second->color);
	Assert::true($first->createdByAi);
	Assert::same('poezie', $first->slug);
	Assert::same($first->id, $repo->findByName('poezie')?->id);
});

test('cover candidates are replaced in order', function (): void {
	$db = TestDatabase::create();
	$books = new BookRepository($db, new FakeClock);
	$bookId = $books->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Manual, 'A', null, null, false, null));
	$repo = new CoverCandidateRepository($db);
	$repo->replace($bookId, [['url' => 'https://x/1', 'volumeId' => 'v1', 'publishedYear' => 2008]]);
	$saved = $repo->replace($bookId, [
		['url' => 'https://x/2', 'volumeId' => 'v2', 'publishedYear' => 2022],
		['url' => 'https://x/3', 'volumeId' => null, 'publishedYear' => null],
	]);
	Assert::same(['https://x/2', 'https://x/3'], array_map(static fn(CoverCandidate $c): string => $c->url, $repo->forBook($bookId)));
	Assert::same([0, 1], array_map(static fn(CoverCandidate $c): int => $c->position, $saved));
	Assert::same(2022, $saved[0]->publishedYear);
});

test('candidate urls are looked up by id in one call', function (): void {
	$db = TestDatabase::create();
	$bookId = \Tests\Helpers\Fixtures::readBook(new BookRepository($db, new FakeClock));
	$repo = new CoverCandidateRepository($db);
	$saved = $repo->replace($bookId, [
		['url' => 'https://x/a', 'volumeId' => 'a', 'publishedYear' => null],
		['url' => 'https://x/b', 'volumeId' => 'b', 'publishedYear' => 2001],
	]);
	Assert::same([$saved[1]->id => 'https://x/b'], $repo->urlsByIds([$saved[1]->id, 999]));
	Assert::same([], $repo->urlsByIds([]));
});
