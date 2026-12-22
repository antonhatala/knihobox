<?php

declare(strict_types=1);

use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\NewBook;
use App\Profile\Profile;
use App\Support\CzechDate;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

test('wish with reservation moves to timeline today', function (): void {
	$db = TestDatabase::create();
	$clock = new FakeClock('2026-12-22T12:00:00+01:00');
	$books = new BookRepository($db, $clock);
	$id = $books->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Manual, 'Sapiens', 'Yuval Noah Harari', null, false, null));
	$db->execute('INSERT INTO reservation (book_id, visitor_hash, created_at) VALUES (?, ?, ?)', [$id, str_repeat('a', 64), 1]);

	$books->moveToTimeline($id, Profile::Anton, $clock->now());

	$book = $books->get($id);
	Assert::same(BookList::Read, $book->list);
	Assert::false($book->unfinished);
	Assert::same('22. prosince 2026', CzechDate::long($book->readDate ?? throw new RuntimeException('Chybí datum.')));
	Assert::same([$id], array_map(fn($b) => $b->id, $books->timeline(Profile::Anton)));
	Assert::same([], $books->wishes(Profile::Anton));
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM reservation'));
});

test('other profile cannot move a wish', function (): void {
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$id = $books->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Manual, 'Sapiens', null, null, false, null));
	$books->moveToTimeline($id, Profile::Anna, $clock->now());
	Assert::same(BookList::Wish, $books->get($id)->list);
});
