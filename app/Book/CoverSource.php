<?php

declare(strict_types=1);

namespace App\Book;

enum CoverSource: string
{
	case Candidate = 'candidate';
	case Photo = 'photo';
	case None = 'none';
}
