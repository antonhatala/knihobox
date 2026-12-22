<?php

declare(strict_types=1);

namespace App\Cover;

final class OpenLibraryLookup implements IsbnCoverLookup
{
	public function origin(): CoverOrigin
	{
		return CoverOrigin::OpenLibrary;
	}

	public function coverUrl(string $isbn): string
	{
		return 'https://covers.openlibrary.org/b/isbn/' . rawurlencode($isbn) . '-L.jpg?default=false';
	}
}
