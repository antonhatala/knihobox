<?php

declare(strict_types=1);

namespace App\Cover;

use App\Enrichment\BookCatalog;
use App\Enrichment\CatalogHit;
use App\Enrichment\PermanentEnrichmentException;
use App\Enrichment\RetryableEnrichmentException;
use Tracy\ILogger;

final class CoverFinder
{
	public const int MaxCovers = 8;

	private const int MaxVolumes = 4;

	private const int MaxEditions = 3;

	/** @var array<string, FoundCover> */
	private array $found = [];

	private int $bookId = 0;

	/** @param list<IsbnCoverLookup> $lookups */
	public function __construct(
		private readonly BookCatalog $catalog,
		private readonly LibraryCatalog $library,
		private readonly CoverFiles $files,
		private readonly ILogger $logger,
		private readonly array $lookups,
	) {
	}

	/**
	 * @param list<CoverCandidate> $current
	 * @return list<FoundCover>
	 */
	public function find(int $bookId, string $title, ?string $author, array $current): array
	{
		$this->found = [];
		$this->bookId = $bookId;
		$hits = $this->attempt(fn(): array => $this->catalog->search($title, $author)) ?? [];

		foreach ($this->volumes($current, $hits) as $volumeId => $volume) {
			if ($this->full()) {
				break;
			}

			$large = $this->attempt(fn(): ?string => $this->catalog->largeCover($volumeId));
			foreach (array_unique(array_filter([$large, $volume['thumbnail']], is_string(...))) as $url) {
				if ($this->add(new CoverCandidateDraft(CoverOrigin::Google, $url, $volumeId, $volume['isbn'], $volume['year']))) {
					break;
				}
			}
		}

		foreach ($this->editions($title, $author, $hits) as $edition) {
			foreach ($this->lookups as $lookup) {
				if ($this->full()) {
					break 2;
				}

				$url = $this->attempt(static fn(): ?string => $lookup->coverUrl($edition->isbn));
				if ($url !== null) {
					$this->add(new CoverCandidateDraft($lookup->origin(), $url, null, $edition->isbn, $edition->year));
				}
			}
		}

		return array_values($this->found);
	}

	/**
	 * @param list<CoverCandidate> $current
	 * @param list<CatalogHit> $hits
	 * @return array<string, array{thumbnail: ?string, isbn: ?string, year: ?int}>
	 */
	private function volumes(array $current, array $hits): array
	{
		usort($current, static fn(CoverCandidate $a, CoverCandidate $b): int => $a->position <=> $b->position);
		$volumes = [];
		foreach ($current as $candidate) {
			if ($candidate->volumeId !== null && !isset($volumes[$candidate->volumeId])) {
				$volumes[$candidate->volumeId] = ['thumbnail' => $candidate->url, 'isbn' => null, 'year' => $candidate->publishedYear];
			}
		}

		foreach ($hits as $hit) {
			if ($hit->coverUrl !== null && !isset($volumes[$hit->volumeId])) {
				$volumes[$hit->volumeId] = ['thumbnail' => $hit->coverUrl, 'isbn' => $hit->isbns[0] ?? null, 'year' => $hit->publishedYear];
			}
		}

		return array_slice($volumes, 0, self::MaxVolumes, true);
	}

	/**
	 * @param list<CatalogHit> $hits
	 * @return list<Edition>
	 */
	private function editions(string $title, ?string $author, array $hits): array
	{
		$editions = [];
		foreach ($this->attempt(fn(): array => $this->library->editions($title, $author)) ?? [] as $edition) {
			$editions[$edition->isbn] ??= $edition;
		}

		foreach ($hits as $hit) {
			if (!Titles::same($hit->title, $title)) {
				continue;
			}

			foreach ($hit->isbns as $isbn) {
				$editions[$isbn] ??= new Edition($isbn, $hit->publishedYear);
			}
		}

		return array_slice(array_values($editions), 0, self::MaxEditions);
	}

	private function add(CoverCandidateDraft $draft): bool
	{
		$path = $this->files->store($draft->url);
		if ($path === null || isset($this->found[$path])) {
			return false;
		}

		$this->found[$path] = new FoundCover($draft->source, $draft->url, $path, $draft->volumeId, $draft->isbn, $draft->year);

		return true;
	}

	private function full(): bool
	{
		return count($this->found) >= self::MaxCovers;
	}

	/**
	 * @template T
	 * @param \Closure(): T $call
	 * @return T|null
	 */
	private function attempt(\Closure $call): mixed
	{
		try {
			return $call();
		} catch (RetryableEnrichmentException | PermanentEnrichmentException | CoverLookupFailed $e) {
			$this->logger->log(sprintf('Obálky pro knihu %d: %s', $this->bookId, $e->getMessage()), ILogger::WARNING);

			return null;
		}
	}
}
