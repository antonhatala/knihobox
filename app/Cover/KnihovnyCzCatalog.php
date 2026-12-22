<?php

declare(strict_types=1);

namespace App\Cover;

use GuzzleHttp\Psr7\Request;
use JsonException;
use Nette\Utils\Strings;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;

final class KnihovnyCzCatalog implements LibraryCatalog
{
	private const string Endpoint = 'https://www.knihovny.cz/api/v1/search';

	private const int MaxEditions = 3;

	public function __construct(
		private readonly ClientInterface $http,
	) {
	}

	public function editions(string $title, ?string $author): array
	{
		$records = $this->records($title, $author);
		$wanted = self::fold($title);
		$matching = [];
		foreach ($records as $index => $record) {
			if (!is_array($record) || !is_string($record['title'] ?? null) || self::fold($record['title']) !== $wanted) {
				continue;
			}

			$matching[] = [
				'index' => $index,
				'cnb' => is_string($record['cnb'] ?? null) && $record['cnb'] !== '',
				'year' => self::year($record['publicationDates'] ?? null),
				'isbns' => is_array($record['isbns'] ?? null) ? array_values(array_filter($record['isbns'], is_string(...))) : [],
			];
		}

		usort($matching, static fn(array $a, array $b): int => [$b['cnb'], $b['year'] ?? 0, $a['index']] <=> [$a['cnb'], $a['year'] ?? 0, $b['index']]);

		$editions = [];
		foreach ($matching as $record) {
			foreach ($record['isbns'] as $raw) {
				$isbn = Isbn::normalize($raw);
				if ($isbn === null || isset($editions[$isbn])) {
					continue;
				}

				$editions[$isbn] = new Edition($isbn, $record['year']);
				if (count($editions) === self::MaxEditions) {
					return array_values($editions);
				}
			}
		}

		return array_values($editions);
	}

	/** @return array<mixed> */
	private function records(string $title, ?string $author): array
	{
		$lookfor = 'title:(' . self::clean(self::beforeColon($title)) . ')';
		$surname = self::surname($author);
		if ($surname !== null) {
			$lookfor .= ' AND author:(' . $surname . ')';
		}

		$query = http_build_query(['lookfor' => $lookfor, 'type' => 'AllFields', 'limit' => 20, 'sort' => 'relevance'])
			. '&filter%5B%5D=' . rawurlencode('language:"Czech"')
			. '&filter%5B%5D=' . rawurlencode('record_format_facet_mv:"0/BOOKS/"');
		foreach (['title', 'isbns', 'cnb', 'publicationDates'] as $field) {
			$query .= '&field%5B%5D=' . $field;
		}

		try {
			$response = $this->http->sendRequest(new Request('GET', self::Endpoint . '?' . $query, ['Accept' => 'application/json']));
		} catch (ClientExceptionInterface $e) {
			throw new CoverLookupFailed('knihovny.cz: ' . $e::class);
		}

		$status = $response->getStatusCode();
		if ($status !== 200) {
			throw new CoverLookupFailed("knihovny.cz: HTTP {$status}");
		}

		try {
			$data = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			throw new CoverLookupFailed('knihovny.cz: neplatný JSON');
		}

		return is_array($data) && is_array($data['records'] ?? null) ? $data['records'] : [];
	}

	private static function fold(string $title): string
	{
		return Strings::webalize(self::beforeColon($title));
	}

	private static function beforeColon(string $title): string
	{
		return trim(explode(':', $title, 2)[0]);
	}

	private static function clean(string $value): string
	{
		return trim(preg_replace('/\s+/u', ' ', str_replace(['(', ')', '"', ':'], ' ', $value)) ?? '');
	}

	private static function surname(?string $author): ?string
	{
		$first = self::clean(explode(',', $author ?? '', 2)[0]);
		if ($first === '') {
			return null;
		}

		$words = explode(' ', $first);

		return end($words);
	}

	private static function year(mixed $dates): ?int
	{
		foreach (is_array($dates) ? $dates : [] as $date) {
			if (is_string($date) && preg_match('/(\d{4})/', $date, $m) === 1) {
				return (int) $m[1];
			}
		}

		return null;
	}
}
