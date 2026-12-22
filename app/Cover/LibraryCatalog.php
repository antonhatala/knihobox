<?php

declare(strict_types=1);

namespace App\Cover;

interface LibraryCatalog
{
	/** @return list<Edition> */
	public function editions(string $title, ?string $author): array;
}
