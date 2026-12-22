<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookRepository;
use App\Cover\PhotoStorage;

final class PhotoPresenter extends SecuredPresenter
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly PhotoStorage $photos,
	) {
	}

	public function actionShow(int $id): void
	{
		$photoPath = $this->books->find($id, $this->profile)->photoPath ?? $this->error();
		try {
			$absolute = $this->photos->absolutePath($photoPath);
		} catch (\InvalidArgumentException) {
			$this->error();
		}

		if (!is_file($absolute)) {
			$this->error();
		}

		$this->sendImage($absolute, $this->photos->contentType($photoPath), 'private, max-age=31536000, immutable');
	}
}
