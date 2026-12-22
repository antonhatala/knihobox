<?php

declare(strict_types=1);

use App\Book\BookCreator;
use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\DatePrecision;
use App\Book\ReadDate;
use App\Enrichment\JobQueue;
use App\Profile\Profile;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{BookCreator, \App\Database\Db} */
function creator(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock;

	return [new BookCreator(new BookRepository($db, $clock), new JobQueue($db, $clock)), $db];
}

test('manual add creates pending book and job', function (): void {
	[$creator, $db] = creator();
	$id = $creator->addManual(Profile::Anton, BookList::Read, 'Malý princ', 'Antoine de Saint-Exupéry', ReadDate::fromParts(DatePrecision::Day, 2026, 12, 22), false);
	Assert::same(
		['status' => 'pending', 'source' => 'manual', 'cover_source' => 'none', 'title' => 'Malý princ'],
		$db->fetch('SELECT status, source, cover_source, title FROM book WHERE id = ?', [$id]),
	);
	Assert::same([['book_id' => $id, 'kind' => 'enrich_text']], $db->fetchAll('SELECT book_id, kind FROM job'));
});

test('manual wish has no date', function (): void {
	[$creator, $db] = creator();
	$id = $creator->addManual(Profile::Anna, BookList::Wish, 'Shoe Dog', null, null, false);
	Assert::same(['list' => 'wish', 'read_on' => null, 'author' => null], $db->fetch('SELECT list, read_on, author FROM book WHERE id = ?', [$id]));
});

test('photo add enqueues recognition', function (): void {
	[$creator, $db] = creator();
	$id = $creator->addPhoto(Profile::Anton, BookList::Read, 'anton/abc.jpg', ReadDate::fromParts(DatePrecision::Day, 2026, 12, 22));
	Assert::same(
		['status' => 'pending', 'source' => 'photo', 'cover_source' => 'photo', 'photo_path' => 'anton/abc.jpg'],
		$db->fetch('SELECT status, source, cover_source, photo_path FROM book WHERE id = ?', [$id]),
	);
	Assert::same([['kind' => 'recognize_photo']], $db->fetchAll('SELECT kind FROM job'));
});
