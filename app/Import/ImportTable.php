<?php

declare(strict_types=1);

namespace App\Import;

final class ImportTable
{
	/** @param list<ImportRow> $rows */
	public static function render(string $profileLabel, array $rows): string
	{
		$lines = [
			"# Kontrola importu: {$profileLabel}",
			'',
			'| Rok | # | Název | Autor | Kategorie | Obálka | Nedočteno | Ze seznamu | Chyba |',
			'|---|---|---|---|---|---|---|---|---|',
		];
		foreach ($rows as $row) {
			$listed = $row->listedTitle !== $row->title || $row->listedAuthor !== $row->author
				? $row->listedTitle . ($row->listedAuthor !== null ? ', ' . $row->listedAuthor : '')
				: '';
			$cover = $row->covers !== [] ? '[obálka](' . $row->covers[0]['url'] . ')' : '';
			$lines[] = '| ' . implode(' | ', array_map(self::cell(...), [
				(string) $row->year,
				(string) $row->position,
				$row->title,
				$row->author ?? '',
				$row->category ?? '',
			])) . ' | ' . $cover . ' | ' . implode(' | ', array_map(self::cell(...), [
				$row->unfinished ? 'ano' : '',
				$listed,
				$row->error ?? '',
			])) . ' |';
		}

		return implode("\n", $lines) . "\n";
	}

	private static function cell(string $value): string
	{
		return str_replace(['|', "\n", "\r"], ['\|', ' ', ' '], $value);
	}
}
