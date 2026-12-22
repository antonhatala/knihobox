<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookList;
use App\Book\BookRepository;
use App\Category\CategoryRepository;
use App\Cover\CoverCandidateRepository;
use App\Cover\CoverFiles;
use App\Cover\PhotoStorage;
use App\Profile\Profile;
use App\Wish\ReservationRateLimit;
use App\Wish\ReservationService;
use App\Wish\WishShareRepository;
use Nette\Application\Attributes\Requires;
use Nette\Application\Responses\FileResponse;

final class PublicWishPresenter extends BasePresenter
{
	private const string VisitorCookie = 'kb_visitor';

	private Profile $owner;

	private string $token;

	public function __construct(
		private readonly WishShareRepository $shares,
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly PhotoStorage $photos,
		private readonly CoverFiles $files,
		private readonly ReservationService $reservations,
		private readonly ReservationRateLimit $rateLimit,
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
		$this->template->token = $this->token;
		$this->template->states = $this->reservations->states(array_map(static fn($book): int => $book->id, $wishes), $this->visitorToken());
		$this->template->owner = $this->owner;
		$this->template->wishes = $wishes;
		$this->template->categories = $categories;
		$this->template->coverUrls = $this->coverLinks($this->covers, $candidateIds, $this->token);
		$this->template->photoUrls = $photoUrls;
		$this->template->noindex = true;
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionReserve(int $id): void
	{
		$this->requireWish($id);
		if ($this->rateLimit->allow($this->clientIp())) {
			$this->reservations->reserve($id, $this->visitorToken() ?? $this->issueVisitorToken());
		}

		$this->backToList($id);
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionCancel(int $id): void
	{
		$this->requireWish($id);
		$visitor = $this->visitorToken();
		if ($visitor !== null && $this->rateLimit->allow($this->clientIp())) {
			$this->reservations->cancel($id, $visitor);
		}

		$this->backToList($id);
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

	public function actionCover(int $id): void
	{
		$candidate = $this->covers->find($id);
		$book = $candidate !== null ? $this->books->find($candidate->bookId, $this->owner) : null;
		if ($candidate === null || $candidate->filePath === null || $book === null || $book->list !== BookList::Wish || !$this->files->exists($candidate->filePath)) {
			$this->error();
		}

		$this->getHttpResponse()->setHeader('Cache-Control', 'private, max-age=86400');
		$this->sendResponse(new FileResponse($this->files->absolutePath($candidate->filePath), basename($candidate->filePath), $this->files->contentType($candidate->filePath), false));
	}

	private function requireWish(int $id): void
	{
		$book = $this->books->find($id, $this->owner);
		if ($book === null || $book->list !== BookList::Wish) {
			$this->error();
		}
	}

	private function backToList(int $id): never
	{
		$this->redirectUrl($this->link('default', ['token' => $this->token]) . '#kniha-' . $id);
	}

	private function visitorToken(): ?string
	{
		$value = $this->getHttpRequest()->getCookie(self::VisitorCookie);

		return is_string($value) && preg_match('/^[0-9a-f]{32}$/D', $value) === 1 ? $value : null;
	}

	private function issueVisitorToken(): string
	{
		$token = bin2hex(random_bytes(16));
		$this->getHttpResponse()->setCookie(self::VisitorCookie, $token, '1 year', '/', null, null, true, 'Lax');

		return $token;
	}

	private function clientIp(): string
	{
		$request = $this->getHttpRequest();

		return ReservationRateLimit::clientIp($request->getHeader('X-Forwarded-For'), $request->getRemoteAddress());
	}
}
