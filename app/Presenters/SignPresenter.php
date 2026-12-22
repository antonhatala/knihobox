<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Forms\FormFactory;
use App\Security\LoginThrottle;
use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Form;
use Nette\Security\AuthenticationException;

final class SignPresenter extends BasePresenter
{
	public function __construct(
		private readonly LoginThrottle $loginThrottle,
		private readonly FormFactory $formFactory,
	) {
	}

	public function actionIn(): void
	{
		if ($this->getUser()->isLoggedIn()) {
			$this->redirect('Profile:choose');
		}
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionOut(): void
	{
		$this->getUser()->logout(true);
		$this->redirect('Sign:in');
	}

	protected function createComponentSignInForm(): Form
	{
		$form = $this->formFactory->create();
		$form->addPassword('password', 'Heslo')
			->setRequired('Zadej heslo.')
			->setHtmlAttribute('autocomplete', 'current-password');
		$form->addSubmit('send', 'Pokračovat');
		$form->addProtection('Vypršel časový limit, zkus to znovu.');
		$form->onSuccess[] = function (Form $form): void {
			$this->signInFormSucceeded($form);
		};

		return $form;
	}

	private function signInFormSucceeded(Form $form): void
	{
		$wait = $this->loginThrottle->secondsUntilRetry();
		if ($wait > 0) {
			$form->addError(sprintf('Příliš mnoho pokusů, zkus to za %d s.', $wait));

			return;
		}

		try {
			$password = $form->getValues('array')['password'] ?? '';
			$this->getUser()->login('', is_string($password) ? $password : '');
			$this->loginThrottle->registerSuccess();
			$this->redirect('Profile:choose');
		} catch (AuthenticationException) {
			$this->loginThrottle->registerFailure();
			$form->addError('Špatné heslo');
		}
	}
}
