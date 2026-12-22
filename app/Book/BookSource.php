<?php

declare(strict_types=1);

namespace App\Book;

enum BookSource: string
{
	case Photo = 'photo';
	case Manual = 'manual';
	case Import = 'import';
}
