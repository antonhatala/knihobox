<?php

declare(strict_types=1);

namespace App\Category;

use App\Database\Db;
use App\Database\Row;
use App\Support\Clock;
use Collator;
use Nette\Utils\Strings;
use RuntimeException;

final class CategoryRepository
{
	public const array ReserveColors = ['#577590', '#BC6C25', '#4D908E', '#A3B18A', '#6B705C', '#C9ADA7'];

	public function __construct(
		private readonly Db $db,
		private readonly Clock $clock,
	) {
	}

	/** @return list<Category> */
	public function all(): array
	{
		$categories = array_map(self::hydrate(...), $this->db->fetchAll('SELECT * FROM category'));
		$collator = new Collator('cs_CZ');
		usort($categories, static fn(Category $a, Category $b): int => (int) $collator->compare($a->name, $b->name));

		return $categories;
	}

	public function get(int $id): Category
	{
		$row = $this->db->fetch('SELECT * FROM category WHERE id = ?', [$id]);

		return $row === null ? throw new RuntimeException("Kategorie {$id} neexistuje.") : self::hydrate($row);
	}

	public function findByName(string $name): ?Category
	{
		$row = $this->db->fetch('SELECT * FROM category WHERE slug = ?', [Strings::webalize($name)]);

		return $row === null ? null : self::hydrate($row);
	}

	public function create(string $name, string $phrase): Category
	{
		$aiCount = Row::int($this->db->fetchField('SELECT COUNT(*) FROM category WHERE created_by_ai = 1'));
		$this->db->execute(
			'INSERT INTO category (name, slug, color, phrase, created_by_ai, created_at) VALUES (?, ?, ?, ?, 1, ?)',
			[
				$name,
				Strings::webalize($name),
				self::ReserveColors[$aiCount % count(self::ReserveColors)],
				$phrase,
				$this->clock->now()->format(DATE_ATOM),
			],
		);

		return $this->get($this->db->lastInsertId());
	}

	/** @param array<string, mixed> $row */
	private static function hydrate(array $row): Category
	{
		return new Category(
			id: Row::int($row['id']),
			name: Row::string($row['name']),
			slug: Row::string($row['slug']),
			color: Row::string($row['color']),
			phrase: Row::string($row['phrase']),
			createdByAi: Row::int($row['created_by_ai']) === 1,
		);
	}
}
