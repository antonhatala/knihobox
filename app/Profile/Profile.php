<?php

declare(strict_types=1);

namespace App\Profile;

enum Profile: string
{
	case Anton = 'anton';
	case Anna = 'anna';

	public function label(): string
	{
		return match ($this) {
			self::Anton => 'Anton',
			self::Anna => 'Anna',
		};
	}

	public function color(): string
	{
		return match ($this) {
			self::Anton => '#2F6F8F',
			self::Anna => '#8E4A6B',
		};
	}
}
