<?php

declare(strict_types=1);

namespace App\Cover;

use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

final class Web
{
	public const string UserAgent = 'Knihobox/1.0';

	public static function get(ClientInterface $http, string $url, string $label, string $accept = 'text/html'): ResponseInterface
	{
		try {
			return $http->sendRequest(new Request('GET', $url, ['User-Agent' => self::UserAgent, 'Accept' => $accept]));
		} catch (ClientExceptionInterface $e) {
			throw new CoverLookupFailed($label . ': ' . $e::class);
		}
	}

	public static function isRedirect(ResponseInterface $response): bool
	{
		return in_array($response->getStatusCode(), [301, 302, 303, 307, 308], true) && $response->getHeaderLine('Location') !== '';
	}

	public static function ogImage(string $html): ?string
	{
		if (preg_match_all('~<meta\s[^>]*>~i', $html, $tags) === false) {
			return null;
		}

		foreach ($tags[0] as $tag) {
			if (preg_match('~\sproperty\s*=\s*["\']og:image["\']~i', $tag) !== 1 || preg_match('~\scontent\s*=\s*["\']([^"\']+)["\']~i', $tag, $m) !== 1) {
				continue;
			}

			return self::https(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
		}

		return null;
	}

	public static function https(string $url): ?string
	{
		if (str_starts_with($url, '//')) {
			$url = 'https:' . $url;
		}

		return str_starts_with($url, 'https://') ? $url : null;
	}
}
