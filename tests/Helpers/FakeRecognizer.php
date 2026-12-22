<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Enrichment\BookRecognizer;
use App\Enrichment\Recognition;
use Throwable;

final class FakeRecognizer implements BookRecognizer
{
	/** @var list<array{string, string|null, string|null}> */
	public array $calls = [];

	public ?\Closure $duringCall = null;

	public function __construct(
		private readonly Recognition|Throwable $result,
	) {
	}

	public static function book(string $title, string $category, string ...$authors): self
	{
		return new self(new Recognition(true, $title, array_values($authors), $category, mb_strtolower($category) . ' knihy', false));
	}

	public function recognizePhoto(string $imagePath, array $categories): Recognition
	{
		$this->calls[] = ['photo', $imagePath, null];

		return $this->answer();
	}

	public function describe(string $title, ?string $author, array $categories): Recognition
	{
		$this->calls[] = ['describe', $title, $author];

		return $this->answer();
	}

	private function answer(): Recognition
	{
		$during = $this->duringCall;
		$this->duringCall = null;
		if ($during !== null) {
			$during();
		}

		if ($this->result instanceof Throwable) {
			throw $this->result;
		}

		return $this->result;
	}
}
