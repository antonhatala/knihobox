<?php

declare(strict_types=1);

namespace App\Forms;

use App\Book\DatePrecision;
use App\Book\ReadDate;
use App\Book\ReadDateInput;
use App\Support\CzechDate;
use DateTimeImmutable;
use InvalidArgumentException;
use Nette\Forms\Control;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;

final class ReadDateControls
{
	public static function add(Form $form, DateTimeImmutable $today, ?ReadDate $current = null): void
	{
		$precision = $current->precision ?? DatePrecision::Day;
		$day = $current?->precision === DatePrecision::Day ? $current->toDb() : $today->format('Y-m-d');
		$month = $current !== null && $current->precision !== DatePrecision::Year ? substr($current->toDb(), 0, 7) : $today->format('Y-m');
		$year = $current?->year() ?? (int) $today->format('Y');

		$form->addRadioList('precision', 'Dočteno', ['day' => 'Přesně', 'month' => 'Jen měsíc', 'year' => 'Jen rok'])
			->setDefaultValue($precision->value);
		$form->addText('day')
			->setHtmlType('date')
			->setHtmlAttribute('max', $today->format('Y-m-d'))
			->setDefaultValue($day);
		$form->addText('month')
			->setHtmlType('month')
			->setHtmlAttribute('max', $today->format('Y-m'))
			->setDefaultValue($month);
		$years = range((int) $today->format('Y'), min(ReadDateInput::MinYear, $year));
		$form->addSelect('year', null, array_combine($years, array_map(strval(...), $years)))
			->setDefaultValue($year);
	}

	/** @return array{day: string, month: string, year: string} */
	public static function labels(Form $form, DateTimeImmutable $today): array
	{
		$labels = ['day' => '', 'month' => '', 'year' => ''];
		foreach (array_keys($labels) as $precision) {
			$control = $form->getComponent($precision);
			$value = $control instanceof Control ? $control->getValue() : null;
			$value = is_scalar($value) ? (string) $value : null;
			try {
				$date = ReadDateInput::parse($precision, $value, $value, $value, $today);
			} catch (InvalidArgumentException) {
				$date = ReadDateInput::parse($precision, $today->format('Y-m-d'), $today->format('Y-m'), $today->format('Y'), $today);
			}
			$labels[$precision] = CzechDate::formLabel($date, $today);
		}

		return $labels;
	}

	public static function parse(Form $form, DateTimeImmutable $today): ?ReadDate
	{
		/** @var array{precision?: string, day?: string, month?: string, year?: int|string} $values */
		$values = $form->getValues('array');
		$precision = $values['precision'] ?? 'day';

		try {
			return ReadDateInput::parse(
				$precision,
				$values['day'] ?? null,
				$values['month'] ?? null,
				isset($values['year']) ? (string) $values['year'] : null,
				$today,
			);
		} catch (InvalidArgumentException $e) {
			$control = $form->getComponent($precision, false);
			if ($control instanceof BaseControl) {
				$control->addError($e->getMessage());
			} else {
				$form->addError($e->getMessage());
			}

			return null;
		}
	}
}
