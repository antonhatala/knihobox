<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookRepository;
use App\Cover\PhotoStorage;
use Nette\Application\Responses\FileResponse;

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

		$this->getHttpResponse()->setHeader('Cache-Control', 'private, max-age=31536000, immutable');
		$this->sendResponse(new FileResponse($absolute, basename($absolute), $this->photos->contentType($photoPath), false));
	}
}
