<?php

declare(strict_types=1);

namespace App\Cover;

enum CoverOrigin: string
{
	case Google = 'google';
	case Dobrovsky = 'dobrovsky';
	case Martinus = 'martinus';
	case OpenLibrary = 'openlibrary';
}
