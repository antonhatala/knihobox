<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Book\Book;
use App\Book\BookCreator;
use App\Book\BookEdit;
use App\Book\BookSeen;
use App\Book\BookEditor;
use App\Book\BookList;
use App\Book\BookRepository;
use App\Category\CategoryRepository;
use App\Book\BookUpdate;
use App\Book\CoverChoice;
use App\Book\CoverSource;
use App\Book\DatePrecision;
use App\Book\LockableField;
use App\Book\ReadDate;
use App\Cover\CoverCandidateRepository;
use App\Cover\PhotoRejected;
use App\Cover\PhotoStorage;
use App\Forms\FormFactory;
use App\Forms\ReadDateControls;
use App\Support\Clock;
use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;
use Nette\Http\IResponse;

final class BookPresenter extends SecuredPresenter
{
	private const int NoteMaxLength = 20_000;

	private BookList $list = BookList::Read;

	private ?Book $book = null;

	public function __construct(
		private readonly BookCreator $creator,
		private readonly BookEditor $editor,
		private readonly BookRepository $books,
		private readonly CategoryRepository $categories,
		private readonly CoverCandidateRepository $covers,
		private readonly PhotoStorage $photos,
		private readonly FormFactory $formFactory,
		private readonly Clock $clock,
	) {
	}

	public function actionAdd(string $list = 'read'): void
	{
		$this->list = BookList::tryFrom($list) ?? BookList::Read;
		$this->activeNav = $this->list === BookList::Wish ? 'wish' : 'timeline';
	}

	public function renderAdd(): void
	{
		$this->template->list = $this->list;
		$this->template->hideNav = true;
		$this->template->dateLabels = $this->list === BookList::Read
			? ReadDateControls::labels($this->getComponent('addForm'), $this->clock->now())
			: [];
	}

	public function actionDetail(int $id): void
	{
		$this->book = $this->loadBook($id);
		$this->activeNav = $this->book->list === BookList::Wish ? 'wish' : 'timeline';
	}

	public function renderDetail(): void
	{
		$book = $this->requireBook();
		$this->template->book = $book;
		$this->template->category = $book->categoryId !== null ? $this->categories->get($book->categoryId) : null;
		$this->template->candidateUrl = $this->candidateUrl($book);
	}

	public function actionEdit(int $id): void
	{
		$this->book = $this->loadBook($id);
		$this->list = $this->book->list;
		$this->activeNav = $this->list === BookList::Wish ? 'wish' : 'timeline';
	}

	public function renderEdit(): void
	{
		$book = $this->requireBook();
		$this->template->book = $book;
		$this->template->hideNav = true;
		$this->template->categoryList = $this->categories->all();
		$candidates = $this->covers->forBook($book->id);
		$coverLinks = $this->coverLinks($this->covers, array_map(static fn($candidate): int => $candidate->id, $candidates));
		$this->template->coverCandidates = array_values(array_filter($candidates, static fn($candidate): bool => isset($coverLinks[$candidate->id])));
		$this->template->coverLinks = $coverLinks;
		$this->template->bookCategory = $book->categoryId !== null ? $this->categories->get($book->categoryId) : null;
		$this->template->dateLabels = $book->list === BookList::Read
			? ReadDateControls::labels($this->getComponent('editForm'), $this->clock->now())
			: [];
	}

	public function actionNote(int $id): void
	{
		$this->book = $this->loadBook($id);
		if ($this->book->list !== BookList::Read) {
			$this->error();
		}

		$this->activeNav = 'timeline';
	}

	public function renderNote(): void
	{
		$this->template->book = $this->requireBook();
		$this->template->hideNav = true;
	}

	public function actionStatus(string $ids = ''): void
	{
		$parsed = [];
		foreach (array_slice(explode(',', $ids), 0, 100) as $part) {
			if (ctype_digit($part) && $part !== '0') {
				$parsed[] = (int) $part;
			}
		}

		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		$this->sendJson(['pending' => $this->books->pendingIds($this->profile, array_values(array_unique($parsed)))]);
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionDelete(int $id): void
	{
		$book = $this->books->delete($id, $this->profile) ?? $this->error();
		if ($book->photoPath !== null) {
			$this->photos->delete($book->photoPath);
		}

		$this->redirect($book->list === BookList::Read ? 'Timeline:default' : 'Wish:default');
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionUpload(): void
	{
		$value = $this->getHttpRequest()->getPost('list');
		$list = (is_string($value) ? BookList::tryFrom($value) : null) ?? BookList::Read;
		$path = $this->storeUploadedPhoto();
		if ($path === null) {
			$this->rejectPhoto($list === BookList::Read ? 'Timeline:default' : 'Wish:default');
		}

		$today = $this->clock->now();
		$readDate = $list === BookList::Read
			? ReadDate::fromParts(DatePrecision::Day, (int) $today->format('Y'), (int) $today->format('n'), (int) $today->format('j'))
			: null;
		$this->creator->addPhoto($this->profile, $list, $path, $readDate);
		$this->finish($list === BookList::Read ? 'Timeline:default' : 'Wish:default');
	}

	#[Requires(methods: 'POST', sameOrigin: true)]
	public function actionReplacePhoto(): void
	{
		$id = $this->getHttpRequest()->getPost('id');
		$book = $this->loadBook(is_string($id) && ctype_digit($id) ? (int) $id : 0);
		$path = $this->storeUploadedPhoto();
		if ($path === null) {
			$this->rejectPhoto('edit', ['id' => $book->id]);
		}

		$this->books->update($book->id, (new BookUpdate)->photo($path)->cover(CoverSource::Photo)->lock(LockableField::Cover));
		if ($book->photoPath !== null) {
			$this->photos->delete($book->photoPath);
		}

		$this->finish('edit', ['id' => $book->id]);
	}

	protected function createComponentAddForm(): Form
	{
		$form = $this->formFactory->create();
		$this->addIdentityControls($form);
		if ($this->list === BookList::Read) {
			ReadDateControls::add($form, $this->clock->now());
			$form->addCheckbox('unfinished', 'Nedočteno');
		}

		$form->addSubmit('send', $this->list === BookList::Read ? 'Uložit knihu' : 'Uložit');
		$form->onSuccess[] = function (Form $form): void {
			$this->addFormSucceeded($form);
		};

		return $form;
	}

	protected function createComponentEditForm(): Form
	{
		$book = $this->requireBook();
		$form = $this->formFactory->create();
		$this->addIdentityControls($form);
		$categories = [];
		foreach ($this->categories->all() as $category) {
			$categories[$category->id] = $category->name;
		}
		$form->addRadioList('category', 'Kategorie', $categories);
		$form->addRadioList('cover', 'Obálka', $this->coverItems($book))
			->setDefaultValue(self::coverValue($book));

		if ($book->list === BookList::Read) {
			ReadDateControls::add($form, $this->clock->now(), $book->readDate);
			$form->addCheckbox('unfinished', 'Nedočteno');
		}

		$form->addSubmit('send', 'Uložit');
		$form->addHidden('seenTitle', $book->title ?? '');
		$form->addHidden('seenAuthor', $book->author ?? '');
		$form->addHidden('seenCategory', $book->categoryId !== null ? (string) $book->categoryId : '');
		$form->addHidden('seenCover', self::coverValue($book) ?? '');
		$form->setDefaults([
			'title' => $book->title,
			'author' => $book->author,
			'category' => $book->categoryId,
			'unfinished' => $book->unfinished,
		]);
		$form->onSuccess[] = function (Form $form): void {
			$this->editFormSucceeded($form);
		};

		return $form;
	}

	protected function createComponentNoteForm(): Form
	{
		$book = $this->requireBook();
		$form = $this->formFactory->create();
		$form->addTextArea('note', 'Poznámka')
			->setDefaultValue($book->note)
			->addRule($form::MaxLength, null, self::NoteMaxLength);
		$form->addSubmit('send', 'Uložit');
		$form->onSuccess[] = function (Form $form) use ($book): void {
			/** @var array{note: string} $values */
			$values = $form->getValues('array');
			$note = trim($values['note']);
			$this->books->update($book->id, BookUpdate::create()->note($note === '' ? null : $note));
			$this->redirect('detail', $book->id);
		};

		return $form;
	}

	private function addIdentityControls(Form $form): void
	{
		$form->addText('title', 'Název')
			->setRequired('Vyplň název.')
			->addRule($form::MaxLength, null, 300);
		$form->addText('author', 'Autor')
			->addRule($form::MaxLength, null, 300);
	}

	private function addFormSucceeded(Form $form): void
	{
		$readDate = null;
		if ($this->list === BookList::Read) {
			$readDate = ReadDateControls::parse($form, $this->clock->now());
			if ($readDate === null) {
				return;
			}
		}

		[$title, $author, , $unfinished] = $this->identityValues($form);
		$this->creator->addManual($this->profile, $this->list, $title, $author, $readDate, $unfinished);
		$this->redirect($this->list === BookList::Read ? 'Timeline:default' : 'Wish:default');
	}

	private function editFormSucceeded(Form $form): void
	{
		$book = $this->requireBook();
		$readDate = null;
		if ($book->list === BookList::Read) {
			$readDate = ReadDateControls::parse($form, $this->clock->now());
			if ($readDate === null) {
				return;
			}
		}

		[$title, $author, $categoryId, $unfinished] = $this->identityValues($form);
		$cover = $form->getComponent('cover');
		$choice = $cover instanceof \Nette\Forms\Controls\RadioList ? self::coverChoice($cover->getValue()) : null;
		try {
			$this->editor->apply($book, new BookEdit($title, $author, $categoryId, $readDate, $unfinished, $choice, self::seen($form)));
		} catch (\InvalidArgumentException $e) {
			$form->addError($e->getMessage());

			return;
		}

		$this->redirect('detail', $book->id);
	}

	/** @return array{string, ?string, ?int, bool} */
	private function identityValues(Form $form): array
	{
		/** @var array{title: string, author: string, category?: int|string|null, unfinished?: bool} $values */
		$values = $form->getValues('array');
		$author = trim($values['author']);
		$category = $values['category'] ?? null;

		return [
			trim($values['title']),
			$author === '' ? null : $author,
			$category === null || $category === '' ? null : (int) $category,
			$values['unfinished'] ?? false,
		];
	}

	private static function seen(Form $form): BookSeen
	{
		$value = static function (string $name) use ($form): ?string {
			$control = $form->getComponent($name);
			$raw = $control instanceof \Nette\Forms\Controls\HiddenField ? $control->getValue() : null;

			return is_string($raw) && $raw !== '' ? $raw : null;
		};
		$category = $value('seenCategory');

		return new BookSeen(
			$value('seenTitle'),
			$value('seenAuthor'),
			$category !== null && ctype_digit($category) ? (int) $category : null,
			self::coverChoice($value('seenCover')),
		);
	}

	/** @return array<string, string> */
	private function coverItems(Book $book): array
	{
		$items = [];
		foreach ($this->covers->forBook($book->id) as $candidate) {
			$items['candidate-' . $candidate->id] = $candidate->publishedYear !== null ? (string) $candidate->publishedYear : 'Obálka';
		}

		if ($book->photoPath !== null) {
			$items['photo'] = 'Moje fotka';
		}

		return $items;
	}

	private static function coverValue(Book $book): ?string
	{
		return match ($book->coverSource) {
			CoverSource::Candidate => $book->coverCandidateId !== null ? 'candidate-' . $book->coverCandidateId : null,
			CoverSource::Photo => $book->photoPath !== null ? 'photo' : null,
			CoverSource::None => null,
		};
	}

	private static function coverChoice(mixed $value): ?CoverChoice
	{
		if ($value === 'photo') {
			return new CoverChoice(CoverSource::Photo, null);
		}

		if (is_string($value) && preg_match('/^candidate-(\d+)$/D', $value, $m) === 1) {
			return new CoverChoice(CoverSource::Candidate, (int) $m[1]);
		}

		return null;
	}

	private function storeUploadedPhoto(): ?string
	{
		$file = $this->getHttpRequest()->getFile('photo');
		if (!$file instanceof FileUpload || !$file->isOk()) {
			return null;
		}

		try {
			return $this->photos->store($this->profile, $file->getTemporaryFile());
		} catch (PhotoRejected) {
			return null;
		}
	}

	/** @param array<string, mixed> $args */
	private function rejectPhoto(string $destination, array $args = []): never
	{
		$message = (new PhotoRejected)->getMessage();
		if ($this->isAjax()) {
			$this->getHttpResponse()->setCode(IResponse::S422_UnprocessableEntity);
			$this->sendJson(['error' => $message]);
		}

		$this->flashMessage($message, 'error');
		$this->redirect($destination, $args);
	}

	/** @param array<string, mixed> $args */
	private function finish(string $destination, array $args = []): never
	{
		if ($this->isAjax()) {
			$this->sendJson(['redirect' => $this->link($destination, $args)]);
		}

		$this->redirect($destination, $args);
	}

	private function loadBook(int $id): Book
	{
		return $this->books->find($id, $this->profile) ?? $this->error();
	}

	private function requireBook(): Book
	{
		return $this->book ?? $this->error();
	}

	private function candidateUrl(Book $book): ?string
	{
		return $book->coverCandidateId !== null ? ($this->coverLinks($this->covers, [$book->coverCandidateId])[$book->coverCandidateId] ?? null) : null;
	}
}
