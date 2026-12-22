<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Cover\Edition;
use App\Cover\LibraryCatalog;

final class FakeLibrary implements LibraryCatalog
{
	/** @var list<array{string, string|null}> */
	public array $searches = [];

	/** @param list<Edition>|\Throwable $editions */
	public function __construct(
		private readonly array|\Throwable $editions = [],
	) {
	}

	public function editions(string $title, ?string $author): array
	{
		$this->searches[] = [$title, $author];
		if ($this->editions instanceof \Throwable) {
			throw $this->editions;
		}

		return $this->editions;
	}
}
