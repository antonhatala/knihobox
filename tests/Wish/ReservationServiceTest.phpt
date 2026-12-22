<?php

declare(strict_types=1);

use App\Book\BookList;
use App\Book\BookRepository;
use App\Book\BookSource;
use App\Book\NewBook;
use App\Database\Db;
use App\Profile\Profile;
use App\Wish\ReservationService;
use App\Wish\ReservationState;
use Tester\Assert;
use Tests\Helpers\FakeClock;
use Tests\Helpers\TestDatabase;

require __DIR__ . '/../bootstrap.php';

const VisitorA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const VisitorB = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

/** @return array{ReservationService, FakeClock, int, Db} */
function reservations(): array
{
	$db = TestDatabase::create();
	$clock = new FakeClock;
	$id = (new BookRepository($db, $clock))->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Manual, 'Sapiens', null, null, false, null));

	return [new ReservationService($db, $clock), $clock, $id, $db];
}

test('reserve and states', function (): void {
	[$service, , $id, $db] = reservations();
	Assert::same(ReservationState::Free, $service->state($id, VisitorA));
	Assert::same(ReservationState::Free, $service->state($id, null));
	Assert::true($service->reserve($id, VisitorA));
	Assert::same(ReservationState::Mine, $service->state($id, VisitorA));
	Assert::same(ReservationState::Taken, $service->state($id, VisitorB));
	Assert::same(ReservationState::Taken, $service->state($id, null));
	Assert::same(hash('sha256', VisitorA), $db->fetchField('SELECT visitor_hash FROM reservation'));
});

test('second reservation fails', function (): void {
	[$service, , $id] = reservations();
	Assert::true($service->reserve($id, VisitorA));
	Assert::false($service->reserve($id, VisitorB));
	Assert::true($service->reserve($id, VisitorA));
	Assert::same(ReservationState::Mine, $service->state($id, VisitorA));
});

test('cancel only own', function (): void {
	[$service, , $id] = reservations();
	$service->reserve($id, VisitorA);
	$service->cancel($id, VisitorB);
	Assert::same(ReservationState::Mine, $service->state($id, VisitorA));
	$service->cancel($id, VisitorA);
	Assert::same(ReservationState::Free, $service->state($id, VisitorA));
	Assert::same(ReservationState::Free, $service->state($id, VisitorB));
});

test('expires after thirty days', function (): void {
	[$service, $clock, $id] = reservations();
	$service->reserve($id, VisitorA);
	$clock->advance('+30 days');
	Assert::same(ReservationState::Taken, $service->state($id, VisitorB));
	$clock->advance('+1 second');
	Assert::same(ReservationState::Free, $service->state($id, VisitorB));
	Assert::same(ReservationState::Free, $service->state($id, VisitorA));
	Assert::true($service->reserve($id, VisitorB));
	Assert::same(ReservationState::Mine, $service->state($id, VisitorB));
});

test('purge expired', function (): void {
	[$service, $clock, $id, $db] = reservations();
	$service->reserve($id, VisitorA);
	Assert::same(0, $service->purgeExpired());
	$clock->advance('+31 days');
	Assert::same(1, $service->purgeExpired());
	Assert::same(0, $db->fetchField('SELECT COUNT(*) FROM reservation'));
});

test('states for many books at once', function (): void {
	[$service, , $id, $db] = reservations();
	$other = (new BookRepository($db, new FakeClock))->create(new NewBook(Profile::Anton, BookList::Wish, BookSource::Manual, 'Jiná', null, null, false, null));
	$service->reserve($id, VisitorA);
	$states = $service->states([$id, $other], VisitorB);
	Assert::same(ReservationState::Taken, $states[$id]);
	Assert::same(ReservationState::Free, $states[$other]);
});
