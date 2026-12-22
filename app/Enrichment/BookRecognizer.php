<?php

declare(strict_types=1);

namespace App\Enrichment;

use App\Category\Category;

interface BookRecognizer
{
	/** @param list<Category> $categories */
	public function recognizePhoto(string $imagePath, array $categories): Recognition;

	/** @param list<Category> $categories */
	public function describe(string $title, ?string $author, array $categories): Recognition;
}
