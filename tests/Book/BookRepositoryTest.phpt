<?php

declare(strict_types=1);

use App\Book\Book;
use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\BookUpdate;
use App\Book\CoverSource;
use App\Book\DatePrecision;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Book\NewBook;
use App\Book\ReadDate;
use App\Profile\Profile;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

function readBook(Profile $profile, string $title, ReadDate $date, bool $unfinished = false): NewBook
{
	return new NewBook($profile, BookList::Read, BookSource::Manual, $title, 'Autor', $date, $unfinished, null);
}

test('timeline order', function (): void {
	$repo = new BookRepository(TestDatabase::create(), new FakeClock);
	$repo->create(readBook(Profile::Anton, 'A', ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12)));
	$repo->create(readBook(Profile::Anton, 'B', ReadDate::fromParts(DatePrecision::Month, 2026, 11)));
	$repo->create(readBook(Profile::Anton, 'C', ReadDate::fromParts(DatePrecision::Year, 2026)));
	$repo->create(readBook(Profile::Anton, 'D', ReadDate::fromParts(DatePrecision::Year, 2026)));
	$repo->create(readBook(Profile::Anton, 'E', ReadDate::fromParts(DatePrecision::Day, 2025, 12, 30)));
	$repo->create(readBook(Profile::Anna, 'F', ReadDate::fromParts(DatePrecision::Day, 2026, 12, 1)));

	Assert::same(['A', 'B', 'D', 'C', 'E'], array_map(static fn(Book $b): ?string => $b->title, $repo->timeline(Profile::Anton)));
});

test('new book is pending with matching cover source', function (): void {
	$repo = new BookRepository(TestDatabase::create(), new FakeClock);
	$manual = $repo->get($repo->create(readBook(Profile::Anton, 'A', ReadDate::fromParts(DatePrecision::Year, 2026))));
	Assert::same(EnrichmentStatus::Pending, $manual->status);
	Assert::same(CoverSource::None, $manual->coverSource);

	$photo = $repo->get($repo->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Photo, null, null, null, false, 'anton/abc.jpg')));
	Assert::same(CoverSource::Photo, $photo->coverSource);
	Assert::same('anton/abc.jpg', $photo->photoPath);
	Assert::null($photo->readDate);
});

test('find ignores other profile', function (): void {
	$repo = new BookRepository(TestDatabase::create(), new FakeClock);
	$annaId = $repo->create(readBook(Profile::Anna, 'F', ReadDate::fromParts(DatePrecision::Day, 2026, 12, 1)));
	Assert::null($repo->find($annaId, Profile::Anton));
	Assert::same('F', $repo->find($annaId, Profile::Anna)?->title);
	Assert::null($repo->delete($annaId, Profile::Anton));
	Assert::notNull($repo->find($annaId, Profile::Anna));
});

test('update merges locks', function (): void {
	$repo = new BookRepository(TestDatabase::create(), new FakeClock);
	$id = $repo->create(readBook(Profile::Anton, 'A', ReadDate::fromParts(DatePrecision::Year, 2026)));
	$repo->update($id, BookUpdate::create()->title('Nový')->lock(LockableField::Title));
	$repo->update($id, BookUpdate::create()->status(EnrichmentStatus::Done)->lock(LockableField::Cover));
	$book = $repo->get($id);
	Assert::same('Nový', $book->title);
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same([LockableField::Title, LockableField::Cover], $book->lockedFields);
	Assert::true($book->isLocked(LockableField::Cover));
	Assert::false($book->isLocked(LockableField::Author));
});

test('count finished excludes unfinished and wishes', function (): void {
	$repo = new BookRepository(TestDatabase::create(), new FakeClock);
	foreach (['A', 'B', 'C'] as $title) {
		$repo->create(readBook(Profile::Anton, $title, ReadDate::fromParts(DatePrecision::Day, 2026, 3, 1)));
	}
	$repo->create(readBook(Profile::Anton, 'U', ReadDate::fromParts(DatePrecision::Day, 2026, 12, 1), unfinished: true));
	$repo->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Manual, 'W', 'Autor', null, false, null));
	Assert::same(3, $repo->countFinished(Profile::Anton));
	Assert::same('C', $repo->lastFinished(Profile::Anton)?->title);
	Assert::same(['W'], array_map(static fn(Book $b): ?string => $b->title, $repo->wishes(Profile::Anton)));
});

test('pending ids only for own profile', function (): void {
	$repo = new BookRepository(TestDatabase::create(), new FakeClock);
	$a = $repo->create(readBook(Profile::Anton, 'A', ReadDate::fromParts(DatePrecision::Year, 2026)));
	$b = $repo->create(readBook(Profile::Anton, 'B', ReadDate::fromParts(DatePrecision::Year, 2026)));
	$c = $repo->create(readBook(Profile::Anna, 'C', ReadDate::fromParts(DatePrecision::Year, 2026)));
	$repo->update($b, BookUpdate::create()->status(EnrichmentStatus::Done));
	Assert::same([$a], $repo->pendingIds(Profile::Anton, [$a, $b, $c]));
});

test('targets books without stored cover', function (): void {
	$db = \Tests\Helpers\TestDatabase::create();
	$books = new BookRepository($db, new \Tests\Helpers\FakeClock);
	$covers = new \App\Cover\CoverCandidateRepository($db);
	$none = \Tests\Helpers\Fixtures::readBook($books, 'Bez obálky');
	$remote = \Tests\Helpers\Fixtures::readBook($books, 'Vzdálená obálka');
	$stored = \Tests\Helpers\Fixtures::readBook($books, 'Uložená obálka');
	$untitled = $books->create(new \App\Book\NewBook(\App\Profile\Profile::Anton, \App\Book\BookList::Read, \App\Book\BookSource::Photo, null, null, ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12), false, 'anton/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg'));
	$remoteCandidate = $covers->replace($remote, [['url' => 'https://g/1', 'volumeId' => 'vol1', 'publishedYear' => null]]);
	$storedCandidate = $covers->replace($stored, [['url' => 'https://d/1', 'volumeId' => null, 'publishedYear' => null, 'filePath' => str_repeat('a', 32) . '.jpg']]);
	$books->update($remote, (new \App\Book\BookUpdate)->cover(\App\Book\CoverSource::Candidate, $remoteCandidate[0]->id));
	$books->update($stored, (new \App\Book\BookUpdate)->cover(\App\Book\CoverSource::Candidate, $storedCandidate[0]->id));
	Assert::same([$none, $remote], $books->idsNeedingCovers(false));
	Assert::same([$none, $remote, $stored], $books->idsNeedingCovers(true));
	Assert::notContains($untitled, $books->idsNeedingCovers(true));
});

test('note is stored without touching anything else', function (): void {
	$repo = new BookRepository(TestDatabase::create(), new FakeClock);
	$id = $repo->create(readBook(Profile::Anna, 'A', ReadDate::fromParts(DatePrecision::Year, 2026), unfinished: true));
	Assert::null($repo->get($id)->note);

	$note = "Kapitola 3\nZkusit příště.\n\nKapitola 7";
	$repo->update($id, BookUpdate::create()->note($note));
	$book = $repo->get($id);
	Assert::same($note, $book->note);
	Assert::same(EnrichmentStatus::Pending, $book->status);
	Assert::same([], $book->lockedFields);

	$repo->update($id, BookUpdate::create()->title('Nový')->status(EnrichmentStatus::Done));
	Assert::same($note, $repo->get($id)->note);

	$repo->update($id, BookUpdate::create()->note(null));
	Assert::null($repo->get($id)->note);
});
