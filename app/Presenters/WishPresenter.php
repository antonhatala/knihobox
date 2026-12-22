<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookList;
use App\Book\BookRepository;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Support\Clock;
use App\Wish\WishShareRepository;
use Nette\Application\Attributes\Requires;

final class WishPresenter extends SecuredPresenter
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly Clock $clock,
		private readonly WishShareRepository $shares,
	) {
		parent::__construct();
	}

	public function renderDefault(?string $share = null): void
	{
		$this->template->shareUrl = $this->link('//PublicWish:default', ['token' => $this->shares->activeToken($this->profile)]);
		$this->template->openShare = $share === '1';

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
		$this->template->coverUrls = $this->coverLinks($this->covers, $candidateIds);
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionRotate(): void
	{
		$this->shares->rotate($this->profile);
		$this->redirect('default', ['share' => '1']);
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
