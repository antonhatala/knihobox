<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\BookRepository;
use App\Cover\CoverCandidateRepository;
use App\Cover\CoverFiles;

final class CoverPresenter extends SecuredPresenter
{
	public function __construct(
		private readonly BookRepository $books,
		private readonly CoverCandidateRepository $covers,
		private readonly CoverFiles $files,
	) {
	}

	public function actionShow(int $id): void
	{
		$candidate = $this->covers->find($id);
		$filePath = $candidate?->filePath;
		if ($candidate === null || $filePath === null || $this->books->find($candidate->bookId, $this->profile) === null || !$this->files->exists($filePath)) {
			$this->error();
		}

		$this->sendImage($this->files->absolutePath($filePath), $this->files->contentType($filePath), 'private, max-age=31536000, immutable');
	}
}
