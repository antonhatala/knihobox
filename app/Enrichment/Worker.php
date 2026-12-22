<?php

declare(strict_types=1);

namespace App\Enrichment;

use App\Book\BookRepository;
use App\Book\BookUpdate;
use App\Book\EnrichmentStatus;
use App\Cover\CoverRefresher;
use Throwable;
use Tracy\ILogger;

final class Worker
{
	public function __construct(
		private readonly JobQueue $queue,
		private readonly Enricher $enricher,
		private readonly CoverRefresher $covers,
		private readonly BookRepository $books,
		private readonly ILogger $logger,
	) {
	}

	public function runOnce(): int
	{
		$processed = 0;
		while (($job = $this->queue->claimNext()) !== null) {
			$processed++;
			if ($job->kind === JobKind::FindCovers) {
				$this->findCovers($job);

				continue;
			}

			try {
				$this->enricher->process($job);
				$this->queue->complete($job);
			} catch (RetryableEnrichmentException $e) {
				$this->logger->log(sprintf('Doplnění knihy %d, pokus %d: %s', $job->bookId, $job->attempts + 1, $e->getMessage()), ILogger::WARNING);
				if (!$this->queue->retryLater($job, $e->getMessage())) {
					$this->markFailed($job);
				}
			} catch (PermanentEnrichmentException $e) {
				$this->logger->log(sprintf('Doplnění knihy %d se nepodařilo: %s', $job->bookId, $e->getMessage()), ILogger::WARNING);
				if ($this->queue->abandon($job, $e->getMessage())) {
					$this->markFailed($job);
				}
			} catch (Throwable $e) {
				$this->logger->log(sprintf('Doplnění knihy %d selhalo: %s: %s', $job->bookId, $e::class, $e->getMessage()), ILogger::EXCEPTION);
				if (!$this->queue->retryLater($job, $e::class)) {
					$this->markFailed($job);
				}
			}
		}

		return $processed;
	}

	private function findCovers(Job $job): void
	{
		try {
			$this->covers->refresh($job->bookId, $job);
			$this->queue->complete($job);
		} catch (Throwable $e) {
			$this->logger->log(sprintf('Obálky pro knihu %d selhaly: %s: %s', $job->bookId, $e::class, $e->getMessage()), ILogger::EXCEPTION);
			if ($this->queue->abandon($job, $e::class) && $this->books->get($job->bookId)->status === EnrichmentStatus::Pending) {
				$this->books->update($job->bookId, (new BookUpdate)->status(EnrichmentStatus::Done));
			}
		}
	}

	private function markFailed(Job $job): void
	{
		$this->books->update($job->bookId, (new BookUpdate)->status(EnrichmentStatus::Failed));
	}
}
