<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Cover\CoverOrigin;
use App\Cover\IsbnCoverLookup;

final class FakeIsbnLookup implements IsbnCoverLookup
{
	/** @var list<string> */
	public array $requests = [];

	public ?\Closure $duringCall = null;

	/** @param array<int|string, string>|\Throwable $byIsbn */
	public function __construct(
		private readonly CoverOrigin $origin,
		private readonly array|\Throwable $byIsbn = [],
	) {
	}

	public function origin(): CoverOrigin
	{
		return $this->origin;
	}

	public function coverUrl(string $isbn): ?string
	{
		$this->requests[] = $isbn;
		if ($this->duringCall !== null) {
			$call = $this->duringCall;
			$this->duringCall = null;
			$call();
		}

		if ($this->byIsbn instanceof \Throwable) {
			throw $this->byIsbn;
		}

		return $this->byIsbn[$isbn] ?? null;
	}
}
