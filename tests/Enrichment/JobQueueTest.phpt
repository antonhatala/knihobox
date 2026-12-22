<?php

declare(strict_types=1);

use App\Book\BookRepository;
use App\Enrichment\Job;
use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;
use App\Enrichment\RetryPolicy;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\Fixtures;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

/** @return array{JobQueue, FakeClock, int, \App\Database\Db} */
function freshQueue(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock('2026-12-22T12:00:00+01:00');
	$bookId = Fixtures::readBook(new BookRepository($db, $clock));

	return [new JobQueue($db, $clock), $clock, $bookId, $db];
}

function claimed(JobQueue $queue): Job
{
	return $queue->claimNext() ?? throw new RuntimeException('Fronta je prázdná.');
}

test('claim respects run after', function (): void {
	[$queue, $clock, $bookId] = freshQueue();
	$queue->enqueue($bookId, JobKind::EnrichText);
	$job = claimed($queue);
	Assert::same(JobKind::EnrichText, $job->kind);
	Assert::true($queue->retryLater($job, 'timeout'));
	Assert::null($queue->claimNext());
	$clock->advance('+31 seconds');
	Assert::same($bookId, $queue->claimNext()?->bookId);
});

test('claimed job is locked', function (): void {
	[$queue, $clock, $bookId] = freshQueue();
	$queue->enqueue($bookId, JobKind::RecognizePhoto);
	Assert::notNull($queue->claimNext());
	Assert::null($queue->claimNext());
	$clock->advance('+6 minutes');
	Assert::notNull($queue->claimNext());
});

test('retry gives up after five attempts', function (): void {
	[$queue, $clock, $bookId, $db] = freshQueue();
	$queue->enqueue($bookId, JobKind::EnrichText);
	$results = [];
	for ($i = 0; $i < RetryPolicy::MaxAttempts; $i++) {
		$clock->advance('+2 hours');
		$job = claimed($queue);
		Assert::same($i, $job->attempts);
		$results[] = $queue->retryLater($job, 'chyba');
	}
	Assert::same([true, true, true, true, false], $results);
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('enqueue resets existing job', function (): void {
	[$queue, $clock, $bookId, $db] = freshQueue();
	$queue->enqueue($bookId, JobKind::RecognizePhoto);
	$job = claimed($queue);
	$queue->retryLater($job, 'chyba');
	$queue->enqueue($bookId, JobKind::EnrichText);
	$again = claimed($queue);
	Assert::same(0, $again->attempts);
	Assert::same(JobKind::EnrichText, $again->kind);
	Assert::same(1, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('complete and abandon remove the job', function (): void {
	[$queue, , $bookId, $db] = freshQueue();
	$queue->enqueue($bookId, JobKind::EnrichText);
	$job = claimed($queue);
	$queue->complete($job);
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
	$queue->enqueue($bookId, JobKind::EnrichText);
	$job = claimed($queue);
	$queue->abandon($job, 'nečitelné');
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
});

test('delays follow the policy', function (): void {
	Assert::same([30, 120, 600, 3600], array_map(RetryPolicy::delay(...), [1, 2, 3, 4]));
});

test('stale claim does not touch a requeued job', function (): void {
	[$queue, , $bookId, $db] = freshQueue();
	$queue->enqueue($bookId, JobKind::EnrichText);
	$job = claimed($queue);
	$queue->enqueue($bookId, JobKind::EnrichText);
	Assert::false($queue->isClaimed($job));
	Assert::false($queue->complete($job));
	Assert::false($queue->abandon($job, 'nečitelné'));
	Assert::true($queue->retryLater($job, 'chyba'));
	$row = $db->fetch('SELECT attempts, locked_until, last_error FROM job');
	Assert::same(['attempts' => 0, 'locked_until' => null, 'last_error' => null], $row);
	$again = claimed($queue);
	Assert::true($queue->isClaimed($again));
	Assert::true($queue->complete($again));
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM job'));
});
