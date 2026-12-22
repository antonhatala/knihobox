<?php

declare(strict_types=1);

namespace App\Import;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ImportRow implements JsonSerializable
{
	/** @param list<array{url: string, volumeId: string, publishedYear: ?int}> $covers */
	public function __construct(
		public int $year,
		public int $position,
		public string $title,
		public ?string $author,
		public ?string $category,
		public ?string $categoryPhrase,
		public bool $unfinished,
		public array $covers,
		public string $listedTitle,
		public ?string $listedAuthor,
		public ?string $error,
	) {
	}

	/** @param array<mixed> $data */
	public static function fromArray(array $data): self
	{
		$covers = [];
		foreach (is_array($data['covers'] ?? null) ? $data['covers'] : [] as $cover) {
			if (!is_array($cover) || !is_string($cover['url'] ?? null) || !is_string($cover['volumeId'] ?? null)) {
				throw new InvalidArgumentException('Neplatná obálka v importu.');
			}

			$year = $cover['publishedYear'] ?? null;
			$covers[] = ['url' => $cover['url'], 'volumeId' => $cover['volumeId'], 'publishedYear' => is_int($year) ? $year : null];
		}

		return new self(
			self::int($data, 'year'),
			self::int($data, 'position'),
			self::string($data, 'title'),
			self::nullableString($data, 'author'),
			self::nullableString($data, 'category'),
			self::nullableString($data, 'categoryPhrase'),
			($data['unfinished'] ?? null) === true,
			$covers,
			self::string($data, 'listedTitle'),
			self::nullableString($data, 'listedAuthor'),
			self::nullableString($data, 'error'),
		);
	}

	/** @return array<string, mixed> */
	public function jsonSerialize(): array
	{
		return get_object_vars($this);
	}

	/** @param array<mixed> $data */
	private static function int(array $data, string $key): int
	{
		$value = $data[$key] ?? null;
		if (!is_int($value)) {
			throw new InvalidArgumentException("Import: chybí {$key}.");
		}

		return $value;
	}

	/** @param array<mixed> $data */
	private static function string(array $data, string $key): string
	{
		$value = $data[$key] ?? null;
		if (!is_string($value) || trim($value) === '') {
			throw new InvalidArgumentException("Import: chybí {$key}.");
		}

		return $value;
	}

	/** @param array<mixed> $data */
	private static function nullableString(array $data, string $key): ?string
	{
		$value = $data[$key] ?? null;
		if ($value !== null && !is_string($value)) {
			throw new InvalidArgumentException("Import: neplatné {$key}.");
		}

		return $value === null || trim($value) === '' ? null : $value;
	}
}
