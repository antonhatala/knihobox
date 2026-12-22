<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookList;
use App\Book\BookRepository;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Support\Clock;
use Nette\Application\Attributes\Requires;

final class WishPresenter extends SecuredPresenter
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly Clock $clock,
	) {
		parent::__construct();
	}

	public function renderDefault(): void
	{
		$wishes = $this->books->wishes($this->profile);
		$categories = [];
		foreach ($this->categories->all() as $category) {
			$categories[$category->id] = $category;
		}

		$candidateIds = [];
		foreach ($wishes as $book) {
			if ($book->coverCandidateId !== null) {
				$candidateIds[] = $book->coverCandidateId;
			}
		}

		$this->template->wishes = $wishes;
		$this->template->categories = $categories;
		$this->template->coverUrls = $this->covers->urlsByIds($candidateIds);
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionMarkRead(int $id): void
	{
		$book = $this->books->find($id, $this->profile);
		if ($book === null || $book->list !== BookList::Wish) {
			$this->error();
		}

		$this->books->moveToTimeline($id, $this->profile, $this->clock->now());
		$this->redirect('Timeline:default');
	}
}
