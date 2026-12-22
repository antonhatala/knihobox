<?php

declare(strict_types=1);

namespace App\Latte;

use Latte\Extension;

final class UiExtension extends Extension
{
	public const string FallbackColor = '#D6D3D1';

	public static function cssColor(mixed $value): string
	{
		return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $value) === 1 ? $value : self::FallbackColor;
	}

	public function getFilters(): array
	{
		return [
			'cssColor' => self::cssColor(...),
		];
	}
}
