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

	public static function inkOn(mixed $background): string
	{
		$hex = self::cssColor($background);
		$channels = array_map(
			static function (string $pair): float {
				$c = hexdec($pair) / 255;

				return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
			},
			str_split(substr($hex, 1), 2),
		);
		$luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

		return $luminance < 0.4 ? '#FFFFFF' : '#222222';
	}

	public function getFilters(): array
	{
		return [
			'cssColor' => self::cssColor(...),
			'inkOn' => self::inkOn(...),
		];
	}
}
