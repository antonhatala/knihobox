<?php

declare(strict_types=1);

namespace Tests\Helpers;

final class Images
{
	public static function png(int $width, int $height, string $salt = ''): string
	{
		$png = "\x89PNG\r\n\x1a\n" . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0));
		if ($salt !== '') {
			$png .= self::chunk('tEXt', "Comment\0" . $salt);
		}

		return $png . self::chunk('IEND', '');
	}

	private static function chunk(string $type, string $data): string
	{
		return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
	}
}
