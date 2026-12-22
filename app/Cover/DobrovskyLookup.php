<?php

declare(strict_types=1);

namespace App\Cover;

use Psr\Http\Client\ClientInterface;

final class DobrovskyLookup implements IsbnCoverLookup
{
	private const string Base = 'https://www.knihydobrovsky.cz';

	private const string Label = 'Dobrovský';

	public function __construct(
		private readonly ClientInterface $http,
	) {
	}

	public function origin(): CoverOrigin
	{
		return CoverOrigin::Dobrovsky;
	}

	public function coverUrl(string $isbn): ?string
	{
		$response = Web::get($this->http, self::Base . '/vyhledavani?search=' . rawurlencode($isbn), self::Label);
		if (Web::isRedirect($response)) {
			$location = $response->getHeaderLine('Location');
			if (str_starts_with($location, '/') && !str_starts_with($location, '//')) {
				$location = self::Base . $location;
			}

			if (!str_starts_with($location, self::Base . '/')) {
				return null;
			}

			$response = Web::get($this->http, $location, self::Label);
		}

		$status = $response->getStatusCode();
		if ($status !== 200) {
			throw new CoverLookupFailed(self::Label . ": HTTP {$status}");
		}

		$html = (string) $response->getBody();
		if (!str_contains($html, '"gtin13":"' . $isbn . '"')) {
			return null;
		}

		return Web::ogImage($html);
	}
}
