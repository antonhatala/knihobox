<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Forms\FormFactory;
use App\Import\ImportException;
use App\Import\Importer;
use App\Support\Plural;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;

final class ImportPresenter extends SecuredPresenter
{
	private const int MaxFileSize = 2 * 1024 * 1024;

	public function __construct(
		private readonly Importer $importer,
		private readonly FormFactory $formFactory,
	) {
		parent::__construct();
	}

	public function renderDefault(): void
	{
		$this->activeNav = 'import';
		$this->template->imported = $this->importer->wasImported($this->profile);
	}

	protected function createComponentImportForm(): Form
	{
		$form = $this->formFactory->create();
		$form->addUpload('file', 'Soubor')
			->setRequired('Vyber soubor.')
			->addRule(Form::MaxFileSize, 'Soubor je moc velký.', self::MaxFileSize)
			->setHtmlAttribute('accept', '.json,application/json');
		$form->addSubmit('send', 'Naimportovat');
		$form->addProtection('Vypršel časový limit, zkus to znovu.');
		$form->onSuccess[] = function (Form $form): void {
			$this->importFormSucceeded($form);
		};

		return $form;
	}

	private function importFormSucceeded(Form $form): void
	{
		$file = $form->getValues('array')['file'] ?? null;
		if (!$file instanceof FileUpload || !$file->isOk()) {
			$form->addError('Soubor nejde načíst.');

			return;
		}

		try {
			$count = $this->importer->import($this->profile, (string) $file->getContents());
		} catch (ImportException $e) {
			$form->addError($e->getMessage());

			return;
		}

		$this->flashMessage('Naimportováno ' . Plural::books($count) . '.');
		$this->redirect('Timeline:default');
	}
}
