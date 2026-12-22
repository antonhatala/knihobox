<?php

declare(strict_types=1);

namespace App\Presenters;

final class BookPresenter extends SecuredPresenter
{
	public function renderEdit(int $id): void
	{
		$this->template->bookId = $id;
	}
}
