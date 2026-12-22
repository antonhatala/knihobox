<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookCreator;
use App\Book\BookList;
use App\Book\ReadDateInput;
use App\Forms\FormFactory;
use App\Support\Clock;
use App\Support\CzechDate;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\BaseControl;

final class BookPresenter extends SecuredPresenter
{
	private BookList $list = BookList::Read;

	public function __construct(
		private readonly BookCreator $creator,
		private readonly FormFactory $formFactory,
		private readonly Clock $clock,
	) {
	}

	public function actionAdd(string $list = 'read'): void
	{
		$this->list = BookList::tryFrom($list) ?? BookList::Read;
	}

	public function renderAdd(): void
	{
		$this->template->list = $this->list;
		$this->template->hideNav = true;
		$this->template->dateLabels = $this->list === BookList::Read ? $this->dateLabels($this->getComponent('addForm')) : [];
	}

	public function renderEdit(int $id): void
	{
		$this->template->bookId = $id;
	}

	protected function createComponentAddForm(): Form
	{
		$today = $this->clock->now();
		$form = $this->formFactory->create();
		$form->addText('title', 'Název')
			->setRequired('Vyplň název.')
			->addRule($form::MaxLength, null, 300);
		$form->addText('author', 'Autor')
			->addRule($form::MaxLength, null, 300);

		if ($this->list === BookList::Read) {
			$form->addRadioList('precision', 'Dočteno', ['day' => 'Přesně', 'month' => 'Jen měsíc', 'year' => 'Jen rok'])
				->setDefaultValue('day');
			$form->addText('day')
				->setHtmlType('date')
				->setHtmlAttribute('max', $today->format('Y-m-d'))
				->setDefaultValue($today->format('Y-m-d'));
			$form->addText('month')
				->setHtmlType('month')
				->setHtmlAttribute('max', $today->format('Y-m'))
				->setDefaultValue($today->format('Y-m'));
			$years = range((int) $today->format('Y'), ReadDateInput::MinYear);
			$form->addSelect('year', null, array_combine($years, array_map(strval(...), $years)))
				->setDefaultValue((int) $today->format('Y'));
			$form->addCheckbox('unfinished', 'Nedočteno');
		}

		$form->addSubmit('send', $this->list === BookList::Read ? 'Uložit knihu' : 'Uložit');
		$form->onSuccess[] = function (Form $form): void {
			$this->addFormSucceeded($form);
		};

		return $form;
	}

	/** @return array{day: string, month: string, year: string} */
	private function dateLabels(Form $form): array
	{
		$today = $this->clock->now();
		$labels = [];
		foreach (['day' => 'Y-m-d', 'month' => 'Y-m', 'year' => 'Y'] as $precision => $format) {
			$control = $form->getComponent($precision);
			$value = $control instanceof \Nette\Forms\Control ? $control->getValue() : null;
			$value = is_scalar($value) ? (string) $value : null;
			try {
				$date = ReadDateInput::parse($precision, $value, $value, $value, $today);
			} catch (\InvalidArgumentException) {
				$date = ReadDateInput::parse($precision, $today->format('Y-m-d'), $today->format('Y-m'), $today->format('Y'), $today);
			}
			$labels[$precision] = CzechDate::formLabel($date, $today);
		}

		return $labels;
	}

	private function addFormSucceeded(Form $form): void
	{
		/** @var array{title: string, author: string, precision?: string, day?: string, month?: string, year?: int|string, unfinished?: bool} $values */
		$values = $form->getValues('array');
		$readDate = null;

		if ($this->list === BookList::Read) {
			try {
				$readDate = ReadDateInput::parse(
					$values['precision'] ?? 'day',
					$values['day'] ?? null,
					$values['month'] ?? null,
					isset($values['year']) ? (string) $values['year'] : null,
					$this->clock->now(),
				);
			} catch (\InvalidArgumentException $e) {
				$control = $form->getComponent($values['precision'] ?? 'day', false);
				if ($control instanceof BaseControl) {
					$control->addError($e->getMessage());
				}

				return;
			}
		}

		$author = trim($values['author']);
		$this->creator->addManual(
			$this->profile,
			$this->list,
			trim($values['title']),
			$author === '' ? null : $author,
			$readDate,
			$values['unfinished'] ?? false,
		);

		$this->redirect($this->list === BookList::Read ? 'Timeline:default' : 'Wish:default');
	}
}
