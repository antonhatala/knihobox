<?php

declare(strict_types=1);

namespace App\Enrichment;

final class RecognitionSchema
{
	/** @return array<string, mixed> */
	public static function get(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'readable' => ['type' => 'boolean'],
				'title' => ['type' => ['string', 'null']],
				'authors' => ['type' => 'array', 'items' => ['type' => 'string']],
				'category' => ['type' => 'string'],
				'category_phrase' => ['type' => 'string'],
				'new_category' => ['type' => 'boolean'],
			],
			'required' => ['readable', 'title', 'authors', 'category', 'category_phrase', 'new_category'],
			'additionalProperties' => false,
		];
	}
}
