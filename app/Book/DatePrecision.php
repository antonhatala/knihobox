<?php

declare(strict_types=1);

namespace App\Book;

enum DatePrecision: string
{
	case Day = 'day';
	case Month = 'month';
	case Year = 'year';
}
