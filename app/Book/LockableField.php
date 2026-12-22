<?php

declare(strict_types=1);

namespace App\Book;

enum LockableField: string
{
	case Title = 'title';
	case Author = 'author';
	case Category = 'category';
	case Cover = 'cover';
}
