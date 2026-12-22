<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Enrichment\BookRecognizer;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('container wires the recognizer', function (): void {
	putenv('ANTHROPIC_API_KEY=sk-test-not-real');
	$container = Bootstrap::boot()->createContainer();
	Assert::type(BookRecognizer::class, $container->getByType(BookRecognizer::class));
	Assert::type(\App\Enrichment\BookCatalog::class, $container->getByType(\App\Enrichment\BookCatalog::class));
});
