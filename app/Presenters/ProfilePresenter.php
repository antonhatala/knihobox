<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookRepository;
use App\Profile\Profile;
use Nette\Application\Attributes\Requires;
use Nette\Security\SimpleIdentity;

final class ProfilePresenter extends BasePresenter
{
	public function __construct(
		private readonly BookRepository $books,
	) {
	}

	protected function startup(): void
	{
		parent::startup();

		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect('Sign:in');
		}
	}

	public function renderChoose(): void
	{
		$this->template->cards = array_map(fn(Profile $profile): array => [
			'profile' => $profile,
			'count' => $this->books->countFinished($profile),
			'last' => $this->books->lastFinished($profile)?->title,
		], Profile::cases());
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionSelect(): void
	{
		$value = $this->getHttpRequest()->getPost('profile');
		$profile = is_string($value) ? Profile::tryFrom($value) : null;
		if ($profile === null) {
			$this->redirect('choose');
		}

		$this->getUser()->login(new SimpleIdentity($profile->value));
		$this->redirect('Timeline:default');
	}
}
