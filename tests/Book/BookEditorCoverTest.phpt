<?php

declare(strict_types=1);

use App\Book\BookEdit;
use App\Book\BookEditor;
use App\Book\BookRepository;
use App\Book\BookUpdate;
use App\Book\CoverChoice;
use App\Book\CoverSource;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Cover\CoverCandidateRepository;
use App\Enrichment\JobQueue;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{BookEditor, BookRepository, CoverCandidateRepository, int, list<\App\Cover\CoverCandidate>} */
function setupCovers(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$covers = new CoverCandidateRepository($db);
	$id = Fixtures::readBook($books, 'Saturnin', 'Zdeněk Jirotka', photo: 'anton/' . str_repeat('c', 32) . '.jpg');
	$saved = $covers->replace($id, [
		['url' => 'https://books.google.com/a', 'volumeId' => 'a', 'publishedYear' => 2022],
		['url' => 'https://books.google.com/b', 'volumeId' => 'b', 'publishedYear' => 2008],
	]);
	$books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $saved[0]->id)->status(EnrichmentStatus::Done));

	return [new BookEditor($books, new JobQueue($db, $clock), $covers), $books, $covers, $id, $saved];
}

function keep(\App\Book\Book $book, ?CoverChoice $cover): BookEdit
{
	return new BookEdit((string) $book->title, $book->author, $book->categoryId, $book->readDate, $book->unfinished, $cover);
}

test('choosing photo locks cover', function (): void {
	[$editor, $books, , $id] = setupCovers();
	$editor->apply($books->get($id), keep($books->get($id), new CoverChoice(CoverSource::Photo, null)));
	$book = $books->get($id);
	Assert::same(CoverSource::Photo, $book->coverSource);
	Assert::null($book->coverCandidateId);
	Assert::same([LockableField::Cover], $book->lockedFields);
	Assert::same(EnrichmentStatus::Done, $book->status);
});

test('choosing another candidate locks cover', function (): void {
	[$editor, $books, , $id, $saved] = setupCovers();
	$editor->apply($books->get($id), keep($books->get($id), new CoverChoice(CoverSource::Candidate, $saved[1]->id)));
	$book = $books->get($id);
	Assert::same($saved[1]->id, $book->coverCandidateId);
	Assert::same([LockableField::Cover], $book->lockedFields);
});

test('same choice locks nothing', function (): void {
	[$editor, $books, , $id, $saved] = setupCovers();
	$editor->apply($books->get($id), keep($books->get($id), new CoverChoice(CoverSource::Candidate, $saved[0]->id)));
	Assert::same([], $books->get($id)->lockedFields);
});

test('foreign candidate rejected', function (): void {
	[$editor, $books, $covers, $id] = setupCovers();
	$otherId = Fixtures::readBook($books, 'Jiná kniha');
	$foreign = $covers->replace($otherId, [['url' => 'https://books.google.com/x', 'volumeId' => 'x', 'publishedYear' => null]]);
	Assert::exception(
		static fn() => $editor->apply($books->get($id), keep($books->get($id), new CoverChoice(CoverSource::Candidate, $foreign[0]->id))),
		InvalidArgumentException::class,
	);
	Assert::exception(
		static fn() => $editor->apply($books->get($id), keep($books->get($id), new CoverChoice(CoverSource::Candidate, null))),
		InvalidArgumentException::class,
	);
});

test('photo choice without photo rejected', function (): void {
	[$editor, $books] = setupCovers();
	$plain = Fixtures::readBook($books, 'Bez fotky');
	Assert::exception(
		static fn() => $editor->apply($books->get($plain), keep($books->get($plain), new CoverChoice(CoverSource::Photo, null))),
		InvalidArgumentException::class,
	);
});
