<?php

declare(strict_types=1);

use App\Book\BookRepository;
use App\Book\BookUpdate;
use App\Book\CoverSource;
use App\Book\EnrichmentStatus;
use App\Book\LockableField;
use App\Cover\CoverCandidateRepository;
use App\Cover\CoverFiles;
use App\Cover\CoverFinder;
use App\Cover\CoverOrigin;
use App\Cover\CoverRefresher;
use App\Cover\Edition;
use App\Database\Db;
use App\Database\Row;
use App\Enrichment\JobKind;
use App\Enrichment\JobQueue;
use Tester\Assert;
use Tests\Helpers\FakeCatalog;
use Tests\Helpers\FakeClock;
use Tests\Helpers\FakeImageServer;
use Tests\Helpers\FakeIsbnLookup;
use Tests\Helpers\FakeLibrary;
use Tests\Helpers\Fixtures;
use Tests\Helpers\MemoryLogger;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

const Isbn1 = '9788000000008';
const Photo = 'anton/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg';

final class RefresherWorld
{
	public Db $db;

	public BookRepository $books;

	public CoverCandidateRepository $covers;

	public JobQueue $queue;

	public FakeIsbnLookup $lookup;

	public FakeCatalog $catalog;

	public CoverFiles $files;

	public CoverRefresher $refresher;

	/**
	 * @param array<int|string, string>|\Throwable $byIsbn
	 * @param list<string> $placeholderUrls
	 */
	public function __construct(array|\Throwable $byIsbn = [Isbn1 => 'https://d/1'], ?FakeCatalog $catalog = null, array $placeholderUrls = [])
	{
		$this->catalog = $catalog ?? new FakeCatalog;
		$this->db = TestDatabase::create();
		$clock = new FakeClock;
		$this->books = new BookRepository($this->db, $clock);
		$this->covers = new CoverCandidateRepository($this->db);
		$this->queue = new JobQueue($this->db, $clock);
		$this->lookup = new FakeIsbnLookup(CoverOrigin::Dobrovsky, $byIsbn);
		$server = new FakeImageServer([
			'https://d/1' => FakeImageServer::cover('https://d/1'),
			'https://d/2' => FakeImageServer::cover('https://d/2'),
			'https://g/1' => FakeImageServer::cover('https://g/1'),
			'https://g/2' => FakeImageServer::cover('https://g/2'),
		]);
		$this->files = new CoverFiles(sys_get_temp_dir() . '/knihobox-refresher-' . bin2hex(random_bytes(6)), $server, array_map(static fn(string $url): string => md5(FakeImageServer::cover($url)), $placeholderUrls));
		$finder = new CoverFinder($this->catalog, new FakeLibrary([new Edition(Isbn1, 2014)]), $this->files, new MemoryLogger, [$this->lookup]);
		$this->refresher = new CoverRefresher($this->db, $this->books, $this->covers, $finder, $this->queue, $this->files);
	}
}

test('unlocked book gets first candidate', function (): void {
	$world = new RefresherWorld;
	$id = Fixtures::readBook($world->books);
	Assert::same(CoverOrigin::Dobrovsky, $world->refresher->refresh($id));
	$book = $world->books->get($id);
	$candidates = $world->covers->forBook($id);
	Assert::count(1, $candidates);
	Assert::same(CoverSource::Candidate, $book->coverSource);
	Assert::same($candidates[0]->id, $book->coverCandidateId);
	Assert::same(CoverOrigin::Dobrovsky, $candidates[0]->source);
	Assert::same(Isbn1, $candidates[0]->isbn);
	Assert::same(2014, $candidates[0]->publishedYear);
	Assert::notNull($candidates[0]->filePath);
});

test('nothing found falls back to photo', function (): void {
	$world = new RefresherWorld([]);
	$withPhoto = Fixtures::readBook($world->books, photo: Photo);
	$without = Fixtures::readBook($world->books);
	Assert::null($world->refresher->refresh($withPhoto));
	Assert::null($world->refresher->refresh($without));
	Assert::same(CoverSource::Photo, $world->books->get($withPhoto)->coverSource);
	Assert::same(CoverSource::None, $world->books->get($without)->coverSource);
});

test('locked photo stays', function (): void {
	$world = new RefresherWorld;
	$id = Fixtures::readBook($world->books, photo: Photo);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Photo)->lock(LockableField::Cover));
	Assert::null($world->refresher->refresh($id));
	Assert::same(CoverSource::Photo, $world->books->get($id)->coverSource);
	Assert::count(1, $world->covers->forBook($id));
});

test('chosen volume stays chosen', function (): void {
	$world = new RefresherWorld([]);
	$id = Fixtures::readBook($world->books);
	$old = $world->covers->replace($id, [
		['url' => 'https://g/1', 'volumeId' => 'vol1', 'publishedYear' => 2001],
		['url' => 'https://g/2', 'volumeId' => 'vol2', 'publishedYear' => 2008],
	]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[1]->id)->status(EnrichmentStatus::Done)->lock(LockableField::Cover));
	Assert::same(CoverOrigin::Google, $world->refresher->refresh($id));
	$book = $world->books->get($id);
	$chosen = $world->covers->find($book->coverCandidateId ?? 0) ?? throw new LogicException('missing');
	Assert::same('vol2', $chosen->volumeId);
	Assert::notNull($chosen->filePath);
	Assert::count(2, $world->covers->forBook($id));
});

test('import locked none gets first candidate', function (): void {
	$world = new RefresherWorld;
	$id = Fixtures::readBook($world->books);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::None)->status(EnrichmentStatus::Done)->lock(LockableField::Cover));
	$world->refresher->refresh($id);
	Assert::same(CoverSource::Candidate, $world->books->get($id)->coverSource);
});

test('pending becomes done', function (): void {
	$world = new RefresherWorld([]);
	$pending = Fixtures::readBook($world->books);
	$failed = Fixtures::readBook($world->books);
	$world->books->update($failed, (new BookUpdate)->status(EnrichmentStatus::Failed));
	$world->refresher->refresh($pending);
	$world->refresher->refresh($failed);
	Assert::same(EnrichmentStatus::Done, $world->books->get($pending)->status);
	Assert::same(EnrichmentStatus::Failed, $world->books->get($failed)->status);
});

test('stale job changes nothing', function (): void {
	$world = new RefresherWorld;
	$id = Fixtures::readBook($world->books);
	$world->queue->enqueue($id, JobKind::FindCovers);
	$job = $world->queue->claimNext() ?? throw new LogicException('no job');
	$world->lookup->duringCall = static fn() => $world->queue->enqueue($id, JobKind::EnrichText);
	Assert::null($world->refresher->refresh($id, $job));
	Assert::same([], $world->covers->forBook($id));
	Assert::same(CoverSource::None, $world->books->get($id)->coverSource);
	Assert::same(EnrichmentStatus::Pending, $world->books->get($id)->status);
	Assert::same('enrich_text', Row::string($world->db->fetchField('SELECT kind FROM job')));
});

test('title change drops old volumes', function (): void {
	$world = new RefresherWorld;
	$id = Fixtures::readBook($world->books, 'Stará kniha');
	$old = $world->covers->replace($id, [['url' => 'https://g/1', 'volumeId' => 'volA', 'publishedYear' => null, 'filePath' => str_repeat('a', 32) . '.png']]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[0]->id)->title('Nová kniha')->status(EnrichmentStatus::Pending));
	Assert::same(CoverOrigin::Dobrovsky, $world->refresher->refresh($id));
	Assert::same([], $world->catalog->largeCoverRequests);
	Assert::same([null], array_map(static fn($candidate) => $candidate->volumeId, $world->covers->forBook($id)));
});

test('locked shop cover survives when it is not found again', function (): void {
	$world = new RefresherWorld([Isbn1 => 'https://d/2']);
	$id = Fixtures::readBook($world->books);
	$file = str_repeat('b', 32) . '.png';
	$old = $world->covers->replace($id, [['url' => 'https://d/1', 'volumeId' => null, 'publishedYear' => 2014, 'source' => CoverOrigin::Dobrovsky, 'isbn' => Isbn1, 'filePath' => $file]]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[0]->id)->status(EnrichmentStatus::Done)->lock(LockableField::Cover));
	Assert::same(CoverOrigin::Dobrovsky, $world->refresher->refresh($id));
	$book = $world->books->get($id);
	$chosen = $world->covers->find($book->coverCandidateId ?? 0) ?? throw new LogicException('missing');
	Assert::same('https://d/1', $chosen->url);
	Assert::same($file, $chosen->filePath);
	Assert::count(2, $world->covers->forBook($id));
});

test('nothing found keeps stored covers of a finished book', function (): void {
	$world = new RefresherWorld(new \App\Cover\CoverLookupFailed('Dobrovský: HTTP 503'));
	$id = Fixtures::readBook($world->books);
	$old = $world->covers->replace($id, [['url' => 'https://d/1', 'volumeId' => null, 'publishedYear' => 2014, 'source' => CoverOrigin::Dobrovsky, 'filePath' => str_repeat('c', 32) . '.png']]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[0]->id)->status(EnrichmentStatus::Done));
	$world->refresher->refresh($id);
	Assert::same([$old[0]->id], array_map(static fn($candidate) => $candidate->id, $world->covers->forBook($id)));
	Assert::same($old[0]->id, $world->books->get($id)->coverCandidateId);
});

test('stored placeholder is dropped even when nothing better is found', function (): void {
	$world = new RefresherWorld([], null, ['https://p/1']);
	$id = Fixtures::readBook($world->books);
	$file = str_repeat('e', 32) . '.png';
	@mkdir(dirname($world->files->absolutePath($file)), 0o775, true);
	file_put_contents($world->files->absolutePath($file), FakeImageServer::cover('https://p/1'));
	$old = $world->covers->replace($id, [['url' => 'https://p/1', 'volumeId' => null, 'publishedYear' => null, 'source' => CoverOrigin::Dobrovsky, 'filePath' => $file]]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[0]->id)->status(EnrichmentStatus::Done));
	Assert::null($world->refresher->refresh($id));
	Assert::same([], $world->covers->forBook($id));
	Assert::same(CoverSource::None, $world->books->get($id)->coverSource);
});

test('failed source keeps stored covers it did not find again', function (): void {
	$world = new RefresherWorld([Isbn1 => 'https://d/1'], new FakeCatalog(new \App\Enrichment\RetryableEnrichmentException('Google Books: HTTP 429')));
	$id = Fixtures::readBook($world->books);
	$file = $world->files->store('https://g/1') ?? throw new LogicException('missing');
	$old = $world->covers->replace($id, [['url' => 'https://g/1', 'volumeId' => 'volA', 'publishedYear' => 2020, 'filePath' => $file]]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[0]->id)->status(EnrichmentStatus::Done));
	Assert::same(CoverOrigin::Google, $world->refresher->refresh($id));
	Assert::same(['https://d/1', 'https://g/1'], array_map(static fn($candidate) => $candidate->url, $world->covers->forBook($id)));
	$chosen = $world->covers->find($world->books->get($id)->coverCandidateId ?? 0) ?? throw new LogicException('missing');
	Assert::same('https://g/1', $chosen->url);
});

test('complete search without result drops unlocked stored covers', function (): void {
	$world = new RefresherWorld([]);
	$id = Fixtures::readBook($world->books);
	$file = $world->files->store('https://g/1') ?? throw new LogicException('missing');
	$old = $world->covers->replace($id, [['url' => 'https://g/1', 'volumeId' => 'volA', 'publishedYear' => 2020, 'filePath' => $file]]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[0]->id)->status(EnrichmentStatus::Done));
	Assert::null($world->refresher->refresh($id));
	Assert::same([], $world->covers->forBook($id));
	Assert::same(CoverSource::None, $world->books->get($id)->coverSource);
});

test('locked stored cover stays when a complete search finds nothing', function (): void {
	$world = new RefresherWorld([]);
	$id = Fixtures::readBook($world->books);
	$file = $world->files->store('https://g/1') ?? throw new LogicException('missing');
	$old = $world->covers->replace($id, [['url' => 'https://g/1', 'volumeId' => 'volA', 'publishedYear' => 2020, 'filePath' => $file]]);
	$world->books->update($id, (new BookUpdate)->cover(CoverSource::Candidate, $old[0]->id)->status(EnrichmentStatus::Done)->lock(LockableField::Cover));
	Assert::same(CoverOrigin::Google, $world->refresher->refresh($id));
	Assert::same($old[0]->id, $world->books->get($id)->coverCandidateId);
});
