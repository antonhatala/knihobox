<?php

declare(strict_types=1);

namespace App\Import;

final class ImportListParser
{
	/** @return list<ListedBook> */
	public function parse(string $markdown): array
	{
		$books = [];
		$year = null;
		$position = 0;
		foreach (preg_split('/\R/u', $markdown) ?: [] as $line) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}

			if (preg_match('/^(#+\s*)?(\d{4})\s*$/D', $line, $match) === 1) {
				$year = (int) $match[2];
				$position = 0;
				continue;
			}

			if ($year === null || str_starts_with($line, '#')) {
				continue;
			}

			$book = self::item($line);
			if ($book !== null) {
				$books[] = new ListedBook($year, ++$position, $book[0], $book[1], $book[2]);
			}
		}

		return $books;
	}

	/** @return array{string, ?string, bool}|null */
	private static function item(string $line): ?array
	{
		$line = (string) preg_replace('/^(\d+\.|[-*])\s+/u', '', $line);
		$unfinished = preg_match('/\(\s*nedočteno celé\s*\)/iu', $line) === 1;
		$line = trim((string) preg_replace('/\s*\(\s*nedočteno celé\s*\)/iu', '', $line));

		$author = null;
		if (preg_match('/^(.*?)\s+-\s+((?:\*\*[^*]+\*\*\s*,?\s*)+)$/u', $line, $match) === 1) {
			$line = trim($match[1]);
			preg_match_all('/\*\*([^*]+)\*\*/u', $match[2], $names);
			$author = implode(', ', array_map(trim(...), $names[1]));
		}

		return $line === '' ? null : [$line, $author, $unfinished];
	}
}
