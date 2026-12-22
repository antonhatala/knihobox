<?php

declare(strict_types=1);

namespace App\Book;

enum EnrichmentStatus: string
{
	case Pending = 'pending';
	case Done = 'done';
	case Failed = 'failed';
}
