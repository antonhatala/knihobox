<?php

declare(strict_types=1);

namespace App\Cover;

use RuntimeException;

final class PhotoRejected extends RuntimeException
{
	public function __construct()
	{
		parent::__construct('Fotku nejde nahrát.');
	}
}
