<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookRepository;
use App\Book\TimelineBuilder;
use App\Category\Category;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;

final class TimelinePresenter extends SecuredPresenter
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly TimelineBuilder $timeline,
	) {
	}

	public function renderDefault(): void
	{
		$books = $this->books->timeline($this->profile);
		$candidateIds = array_values(array_filter(array_map(static fn($book) => $book->coverCandidateId, $books)));

		$this->template->years = $this->timeline->build($books);
		$this->template->categories = $this->categoryMap();
		$this->template->coverUrls = $this->coverLinks($this->covers, $candidateIds);
	}

	/** @return array<int, Category> */
	private function categoryMap(): array
	{
		$map = [];
		foreach ($this->categories->all() as $category) {
			$map[$category->id] = $category;
		}

		return $map;
	}
}
