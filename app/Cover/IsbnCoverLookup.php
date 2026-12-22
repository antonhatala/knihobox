<?php

declare(strict_types=1);

namespace App\Cover;

interface IsbnCoverLookup
{
	public function origin(): CoverOrigin;

	public function coverUrl(string $isbn): ?string;
}
