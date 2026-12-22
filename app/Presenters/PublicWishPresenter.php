<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookList;
use App\Book\BookRepository;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Cover\PhotoStorage;
use App\Profile\Profile;
use App\Wish\WishShareRepository;
use Nette\Application\Responses\FileResponse;
use Nette\Application\UI\Presenter;

final class PublicWishPresenter extends Presenter
{
	private Profile $owner;

	private string $token;

	public function __construct(
		private readonly WishShareRepository $shares,
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly PhotoStorage $photos,
	) {
		parent::__construct();
	}

	protected function startup(): void
	{
		parent::startup();
		$response = $this->getHttpResponse();
		$response->setHeader('X-Robots-Tag', 'noindex');
		$response->setHeader('Referrer-Policy', 'no-referrer');

		$token = $this->getParameter('token');
		$owner = is_string($token) ? $this->shares->profileForToken($token) : null;
		if (!is_string($token) || $owner === null) {
			$this->error();
		}

		$this->owner = $owner;
		$this->token = $token;
	}

	public function renderDefault(): void
	{
		$wishes = array_values(array_filter(
			$this->books->wishes($this->owner),
			static fn($book): bool => $book->title !== null,
		));
		$categories = [];
		foreach ($this->categories->all() as $category) {
			$categories[$category->id] = $category;
		}

		$candidateIds = [];
		$photoUrls = [];
		foreach ($wishes as $book) {
			if ($book->coverCandidateId !== null) {
				$candidateIds[] = $book->coverCandidateId;
			}

			if ($book->photoPath !== null) {
				$photoUrls[$book->id] = $this->link('photo', ['token' => $this->token, 'id' => $book->id, 'v' => substr(basename($book->photoPath), 0, 8)]);
			}
		}

		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		$this->template->owner = $this->owner;
		$this->template->wishes = $wishes;
		$this->template->categories = $categories;
		$this->template->coverUrls = $this->covers->urlsByIds($candidateIds);
		$this->template->photoUrls = $photoUrls;
		$this->template->noindex = true;
	}

	public function actionPhoto(int $id): void
	{
		$book = $this->books->find($id, $this->owner);
		if ($book === null || $book->list !== BookList::Wish || $book->photoPath === null) {
			$this->error();
		}

		try {
			$absolute = $this->photos->absolutePath($book->photoPath);
		} catch (\InvalidArgumentException) {
			$this->error();
		}

		if (!is_file($absolute)) {
			$this->error();
		}

		$this->getHttpResponse()->setHeader('Cache-Control', 'private, max-age=86400');
		$this->sendResponse(new FileResponse($absolute, basename($absolute), $this->photos->contentType($book->photoPath), false));
	}
}
