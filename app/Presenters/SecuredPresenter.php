<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Profile\Profile;

abstract class SecuredPresenter extends BasePresenter
{
	protected Profile $profile;

	protected ?string $activeNav = null;

	protected function startup(): void
	{
		parent::startup();

		$user = $this->getUser();
		if (!$user->isLoggedIn()) {
			$this->redirect('Sign:in');
		}

		$id = $user->getId();
		$profile = is_string($id) ? Profile::tryFrom($id) : null;
		if ($profile === null) {
			$this->redirect('Profile:choose');
		}

		$this->profile = $profile;
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();

		$this->template->profile = $this->profile;
		$this->template->profiles = Profile::cases();
		$this->template->activeNav = $this->activeNav ?? match ($this->getName()) {
			'Wish' => 'wish',
			'Stats' => 'stats',
			default => 'timeline',
		};
	}
}
