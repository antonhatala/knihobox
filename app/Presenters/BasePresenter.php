<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Cover\CoverCandidateRepository;
use Nette\Application\UI\Presenter;

abstract class BasePresenter extends Presenter
{
	public function formatTemplateFiles(): array
	{
		return [
			__DIR__ . "/../Templates/{$this->getName()}/{$this->getView()}.latte",
		];
	}

	/**
	 * @param list<int> $candidateIds
	 * @return array<int, string>
	 */
	protected function coverLinks(CoverCandidateRepository $covers, array $candidateIds, ?string $token = null): array
	{
		$links = [];
		foreach ($covers->filesByIds($candidateIds) as $id => $file) {
			$params = ['id' => $id, 'v' => substr($file, 0, 8)];
			$links[$id] = $token === null
				? $this->link('Cover:show', $params)
				: $this->link('PublicWish:cover', $params + ['token' => $token]);
		}

		return $links;
	}

	public function formatLayoutTemplateFiles(): array
	{
		return [
			__DIR__ . '/../Templates/@layout.latte',
		];
	}
}
