<?php

declare(strict_types=1);

namespace App\Book;

enum BookList: string
{
	case Read = 'read';
	case Wish = 'wish';
}
