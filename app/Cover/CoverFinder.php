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

	private bool $complete = true;

	private bool $withoutAuthor = false;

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
		$this->complete = true;
		$this->withoutAuthor = false;
		$hits = $this->hits($title, $author);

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

		$editions = $this->editions($title, $author, $hits);
		foreach ($editions as $edition) {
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

		$this->logger->log(sprintf(
			'Obálky pro knihu %d: výsledky Google %d%s, ISBN %s, nalezeno %s.',
			$bookId,
			count($hits),
			$this->withoutAuthor ? ' bez autora' : '',
			$editions === [] ? 'žádné' : implode(', ', array_map(static fn(Edition $edition): string => $edition->isbn, $editions)),
			$this->sources(),
		), ILogger::INFO);

		return array_values($this->found);
	}

	public function complete(): bool
	{
		return $this->complete;
	}

	/** @return list<CatalogHit> */
	private function hits(string $title, ?string $author): array
	{
		$hits = $this->attempt(fn(): array => $this->catalog->search($title, $author));
		if ($hits === null) {
			return [];
		}

		$main = Titles::main($title);
		$hits = $author !== null ? self::best($hits, $title, Titles::Other) : self::withoutAuthor($hits, $title);
		if ($hits !== [] || ($author === null && $main === $title)) {
			return $hits;
		}

		$this->withoutAuthor = true;
		$fallback = $this->attempt(fn(): array => $this->catalog->search($main, null)) ?? [];
		if ($author === null) {
			return self::withoutAuthor($fallback, $title);
		}

		return self::best(array_values(array_filter($fallback, static fn(CatalogHit $hit): bool => Authors::resemble($hit->authors, $author))), $title, Titles::Longer);
	}

	/**
	 * @param list<CatalogHit> $hits
	 * @return list<CatalogHit>
	 */
	private static function withoutAuthor(array $hits, string $title): array
	{
		return self::words(Titles::main($title)) >= 2 ? self::best($hits, $title, Titles::Shorter) : [];
	}

	/**
	 * @param list<CatalogHit> $hits
	 * @return list<CatalogHit>
	 */
	private static function best(array $hits, string $title, int $minimum): array
	{
		return Titles::best($hits, static fn(CatalogHit $hit): string => $hit->title, $title, $minimum);
	}

	private static function words(string $text): int
	{
		return count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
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
		$library = $author !== null || self::words(Titles::main($title)) >= 2
			? $this->attempt(fn(): array => $this->library->editions($title, $author)) ?? []
			: [];
		foreach ($library as $edition) {
			$editions[$edition->isbn] ??= $edition;
		}

		foreach ($hits as $hit) {
			if (Titles::rank($hit->title, $title) < Titles::Longer) {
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

	private function sources(): string
	{
		$counts = [];
		foreach ($this->found as $cover) {
			$counts[$cover->source->value] = ($counts[$cover->source->value] ?? 0) + 1;
		}

		$parts = [];
		foreach ($counts as $source => $count) {
			$parts[] = "$source $count";
		}

		return $parts === [] ? 'nic' : implode(', ', $parts);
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
			$this->complete = false;
			$this->logger->log(sprintf('Obálky pro knihu %d: %s', $this->bookId, $e->getMessage()), ILogger::WARNING);

			return null;
		}
	}
}
