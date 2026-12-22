<?php

declare(strict_types=1);

namespace App\Cover;

use Psr\Http\Client\ClientInterface;

final class MartinusLookup implements IsbnCoverLookup
{
	private const string Base = 'https://www.martinus.cz';

	private const string Label = 'Martinus';

	public function __construct(
		private readonly ClientInterface $http,
	) {
	}

	public function origin(): CoverOrigin
	{
		return CoverOrigin::Martinus;
	}

	public function coverUrl(string $isbn): ?string
	{
		$search = $this->page(self::Base . '/search?q=' . rawurlencode($isbn));
		if (preg_match('~class="product-cover[^"]*"[^>]*href="(/[^"]+/kniha)"~', $search, $m) !== 1) {
			return null;
		}

		$product = $this->page(self::Base . html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
		if (!str_contains($product, '"isbn":"' . $isbn . '"')) {
			return null;
		}

		return Web::ogImage($product);
	}

	private function page(string $url): string
	{
		$response = Web::get($this->http, $url, self::Label);
		$status = $response->getStatusCode();
		if ($status !== 200) {
			throw new CoverLookupFailed(self::Label . ": HTTP {$status}");
		}

		return (string) $response->getBody();
	}
}
