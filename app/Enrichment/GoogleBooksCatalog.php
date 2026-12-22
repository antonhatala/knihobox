<?php

declare(strict_types=1);

namespace App\Enrichment;

use GuzzleHttp\Psr7\Request;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;

final class GoogleBooksCatalog implements BookCatalog
{
	private const string Endpoint = 'https://www.googleapis.com/books/v1/volumes';

	public function __construct(
		private readonly ClientInterface $http,
		#[\SensitiveParameter]
		private readonly string $apiKey,
	) {
	}

	public function search(string $title, ?string $author): array
	{
		$q = 'intitle:' . self::term($title);
		if ($author !== null && trim($author) !== '') {
			$q .= ' inauthor:' . self::term($author);
		}

		$params = ['q' => $q, 'maxResults' => 10, 'printType' => 'books'];
		if ($this->apiKey !== '') {
			$params['key'] = $this->apiKey;
		}

		try {
			$response = $this->http->sendRequest(new Request('GET', self::Endpoint . '?' . http_build_query($params), ['Accept' => 'application/json']));
		} catch (ClientExceptionInterface $e) {
			throw new RetryableEnrichmentException('Google Books: ' . $e::class);
		}

		$status = $response->getStatusCode();
		if ($status !== 200) {
			throw new RetryableEnrichmentException("Google Books: HTTP {$status}");
		}

		try {
			$data = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			throw new RetryableEnrichmentException('Google Books: neplatný JSON');
		}

		$items = is_array($data) && is_array($data['items'] ?? null) ? $data['items'] : [];
		$hits = [];
		foreach ($items as $item) {
			$hit = is_array($item) ? self::hit($item) : null;
			if ($hit !== null) {
				$hits[] = $hit;
			}
		}

		return $hits;
	}

	private static function term(string $value): string
	{
		$value = trim(str_replace('"', '', $value));

		return preg_match('/\s/u', $value) === 1 ? '"' . $value . '"' : $value;
	}

	/** @param array<mixed> $item */
	private static function hit(array $item): ?CatalogHit
	{
		$id = $item['id'] ?? null;
		$info = $item['volumeInfo'] ?? null;
		if (!is_string($id) || !is_array($info) || !is_string($info['title'] ?? null)) {
			return null;
		}

		$authors = is_array($info['authors'] ?? null)
			? array_values(array_filter($info['authors'], is_string(...)))
			: [];
		$date = $info['publishedDate'] ?? null;
		$year = is_string($date) && preg_match('/^(\d{4})/', $date, $m) === 1 ? (int) $m[1] : null;
		$links = $info['imageLinks'] ?? null;
		$thumbnail = is_array($links) && is_string($links['thumbnail'] ?? null) ? $links['thumbnail'] : null;

		return new CatalogHit($id, $info['title'], $authors, $year, $thumbnail !== null ? self::normalizeCover($thumbnail) : null);
	}

	private static function normalizeCover(string $url): string
	{
		$url = preg_replace('~^http://~', 'https://', $url) ?? $url;

		return str_replace(['&edge=curl', '?edge=curl&'], ['', '?'], $url);
	}
}
