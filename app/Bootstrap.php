<?php

declare(strict_types=1);

namespace App;

use Nette\Bootstrap\Configurator;

final class Bootstrap
{
	public const array EnvDefaults = [
		'APP_PASSWORD_HASH' => '',
		'ANTHROPIC_API_KEY' => '',
		'GOOGLE_BOOKS_API_KEY' => '',
		'BACKUP_STORAGE_ENDPOINT' => '',
		'BACKUP_STORAGE_ZONE' => '',
		'BACKUP_STORAGE_PASSWORD' => '',
	];

	public static function boot(): Configurator
	{
		$appDir = dirname(__DIR__);

		$debugMode = in_array(getenv('APP_ENV'), ['development', 'local'], true);

		$configurator = new Configurator;
		$configurator->setDebugMode($debugMode);
		$configurator->enableTracy($appDir . '/log');

		$configurator->setTempDirectory($appDir . '/temp');

		$env = getenv();
		$env['DATABASE_PATH'] = self::resolveDatabasePath();
		$env += self::EnvDefaults;
		$configurator->addDynamicParameters(['env' => $env]);

		$configurator->createRobotLoader()
			->addDirectory(__DIR__)
			->register();

		$configurator->addConfig($appDir . '/config/config.neon');

		if ($debugMode) {
			$configurator->addConfig($appDir . '/config/config.dev.neon');
		}

		$localConfig = $appDir . '/config/config.local.neon';
		if (is_file($localConfig)) {
			$configurator->addConfig($localConfig);
		}

		return $configurator;
	}

	public static function resolveDatabasePath(): string
	{
		$path = getenv('DATABASE_PATH');

		return $path !== false && $path !== '' ? $path : dirname(__DIR__) . '/var/knihobox.db';
	}
}
