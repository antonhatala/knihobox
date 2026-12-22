<?php

declare(strict_types=1);

namespace Tests\Helpers;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class FakeImageServer implements ClientInterface
{
	/** @var list<string> */
	public array $requested = [];

	/** @param array<string, string|int> $routes */
	public function __construct(
		private readonly array $routes = [],
	) {
	}

	public static function cover(string $url): string
	{
		return Images::png(300, 450, $url);
	}

	public function sendRequest(RequestInterface $request): ResponseInterface
	{
		$url = (string) $request->getUri();
		$this->requested[] = $url;
		$route = $this->routes[$url] ?? 404;

		return is_int($route) ? new Response($route) : new Response(200, ['Content-Type' => 'image/png'], $route);
	}
}
