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
		$router->addRoute('prani/<token [0-9A-Za-z]{16}>', 'PublicWish:default');
		$router->addRoute('prani/<token [0-9A-Za-z]{16}>/foto/<id \\d+>', 'PublicWish:photo');
		$router->addRoute('prani/<token [0-9A-Za-z]{16}>/obalka/<id \\d+>', 'PublicWish:cover');
		$router->addRoute('prani/<token [0-9A-Za-z]{16}>/<action reserve|cancel>/<id \\d+>', 'PublicWish:default');
		$router->addRoute('<presenter>/<action>[/<id>]', 'Timeline:default');

		return $router;
	}
}
