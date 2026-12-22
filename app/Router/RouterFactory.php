<?php

declare(strict_types=1);

namespace App\Router;

use Nette\Application\Routers\RouteList;

final class RouterFactory
{
	public static function createRouter(): RouteList
	{
		$router = new RouteList;
		$router->addRoute('', 'Timeline:default');
		$router->addRoute('<presenter>/<action>[/<id>]', 'Timeline:default');

		return $router;
	}
}
