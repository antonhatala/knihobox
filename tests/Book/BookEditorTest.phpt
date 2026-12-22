<?php

declare(strict_types=1);

use App\Book\BookEdit;
use App\Book\BookEditor;
use App\Book\BookRepository;
use App\Book\BookUpdate;
use App\Book\CoverChoice;
use App\Book\DatePrecision;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Book\ReadDate;
use App\Book\CoverSource;
use App\Database\Db;
use App\Enrichment\JobQueue;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{BookEditor, BookRepository, Db, int} */
function editorWithBook(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$id = Fixtures::readBook($books, 'Saturnin', 'Zdeněk Jirotka', date: ReadDate::fromParts(DatePrecision::Day, 2026, 11, 12), photo: 'anton/' . str_repeat('d', 32) . '.jpg');
	$books->update($id, (new BookUpdate)->status(EnrichmentStatus::Done)->category(1));
	$db->execute('DELETE FROM job');

	return [new BookEditor($books, new JobQueue($db, $clock), new \App\Cover\CoverCandidateRepository($db)), $books, $db, $id];
}

/** @param array{title?: string, author?: ?string, categoryId?: ?int, readDate?: ?ReadDate, unfinished?: bool, cover?: ?CoverChoice} $o */
function sameAs(\App\Book\Book $book, array $o = []): BookEdit
{
	return new BookEdit(
		array_key_exists('title', $o) ? $o['title'] : (string) $book->title,
		array_key_exists('author', $o) ? $o['author'] : $book->author,
		array_key_exists('categoryId', $o) ? $o['categoryId'] : $book->categoryId,
		array_key_exists('readDate', $o) ? $o['readDate'] : $book->readDate,
		$o['unfinished'] ?? $book->unfinished,
		$o['cover'] ?? null,
	);
}

test('changed fields are locked', function (): void {
	[$editor, $books, $db, $id] = editorWithBook();
	$editor->apply($books->get($id), sameAs($books->get($id), ['categoryId' => 2]));
	$book = $books->get($id);
	Assert::same([LockableField::Category], $book->lockedFields);
	Assert::same(2, $book->categoryId);
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('title change requeues', function (): void {
	[$editor, $books, $db, $id] = editorWithBook();
	$editor->apply($books->get($id), sameAs($books->get($id), ['title' => 'Saturnin a teta Kateřina']));
	$book = $books->get($id);
	Assert::same([LockableField::Title], $book->lockedFields);
	Assert::same('Saturnin a teta Kateřina', $book->title);
	Assert::same(EnrichmentStatus::Pending, $book->status);
	Assert::same(['kind' => 'enrich_text'], $db->fetch('SELECT kind FROM job WHERE book_id = ?', [$id]));
});

test('author change requeues and locks author', function (): void {
	[$editor, $books, $db, $id] = editorWithBook();
	$editor->apply($books->get($id), sameAs($books->get($id), ['author' => 'Z. Jirotka']));
	Assert::same([LockableField::Author], $books->get($id)->lockedFields);
	Assert::same(1, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('failed book requeues on save', function (): void {
	[$editor, $books, $db, $id] = editorWithBook();
	$books->update($id, (new BookUpdate)->title(null)->author(null)->status(EnrichmentStatus::Failed));
	$editor->apply($books->get($id), sameAs($books->get($id), ['title' => 'Hobit', 'author' => null]));
	$book = $books->get($id);
	Assert::same(EnrichmentStatus::Pending, $book->status);
	Assert::same('Hobit', $book->title);
	Assert::same(1, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('unchanged save locks nothing', function (): void {
	[$editor, $books, $db, $id] = editorWithBook();
	$editor->apply($books->get($id), sameAs($books->get($id)));
	$book = $books->get($id);
	Assert::same([], $book->lockedFields);
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('date and unfinished save without locks', function (): void {
	[$editor, $books, , $id] = editorWithBook();
	$editor->apply($books->get($id), sameAs($books->get($id), ['readDate' => ReadDate::fromParts(DatePrecision::Month, 2025, 3), 'unfinished' => true]));
	$book = $books->get($id);
	Assert::same([], $book->lockedFields);
	Assert::same('2025-03-01', $book->readDate?->toDb());
	Assert::true($book->unfinished);
});

test('cover choice locks cover', function (): void {
	[$editor, $books, , $id] = editorWithBook();
	$editor->apply($books->get($id), sameAs($books->get($id), ['cover' => new CoverChoice(CoverSource::Photo, null)]));
	Assert::same([], $books->get($id)->lockedFields);
	$editor->apply($books->get($id), sameAs($books->get($id), ['cover' => new CoverChoice(CoverSource::None, null)]));
	$book = $books->get($id);
	Assert::same([LockableField::Cover], $book->lockedFields);
	Assert::same(CoverSource::None, $book->coverSource);
});

test('stale form keeps what enrichment filled in', function (): void {
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$covers = new \App\Cover\CoverCandidateRepository($db);
	$editor = new BookEditor($books, new JobQueue($db, $clock), $covers);
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$seen = $books->get($id);
	$candidates = $covers->replace($id, [['url' => 'https://books.google.com/books/content?id=v1', 'volumeId' => 'v1', 'publishedYear' => 2020]]);
	$books->update($id, (new BookUpdate)->status(EnrichmentStatus::Done)->title('Malý princ')->author('Antoine de Saint-Exupéry')->category(1)->cover(CoverSource::Candidate, $candidates[0]->id));
	$db->execute('DELETE FROM job');
	$newDate = ReadDate::fromParts(DatePrecision::Day, 2026, 12, 20);
	$editor->apply($books->get($id), new BookEdit('Maly princ', null, null, $newDate, false, null, \App\Book\BookSeen::of($seen)));
	$book = $books->get($id);
	Assert::same('Malý princ', $book->title);
	Assert::same('Antoine de Saint-Exupéry', $book->author);
	Assert::same(1, $book->categoryId);
	Assert::same(CoverSource::Candidate, $book->coverSource);
	Assert::same([], $book->lockedFields);
	Assert::same('2026-12-20', $book->readDate?->toDb());
	Assert::same(EnrichmentStatus::Done, $book->status);
	Assert::same(0, \App\Database\Row::int($db->fetchField('SELECT COUNT(*) FROM job')));
});

test('stale form still applies what the user changed', function (): void {
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$books = new BookRepository($db, $clock);
	$editor = new BookEditor($books, new JobQueue($db, $clock), new \App\Cover\CoverCandidateRepository($db));
	$id = Fixtures::readBook($books, 'Maly princ', null);
	$seen = $books->get($id);
	$books->update($id, (new BookUpdate)->status(EnrichmentStatus::Done)->title('Malý princ')->author('Antoine de Saint-Exupéry')->category(1));
	$db->execute('DELETE FROM job');
	$editor->apply($books->get($id), new BookEdit('Maly princ', null, 2, $seen->readDate, false, null, \App\Book\BookSeen::of($seen)));
	$book = $books->get($id);
	Assert::same('Malý princ', $book->title);
	Assert::same(2, $book->categoryId);
	Assert::same([LockableField::Category], $book->lockedFields);
});
