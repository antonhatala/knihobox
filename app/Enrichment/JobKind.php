<?php

declare(strict_types=1);

namespace App\Enrichment;

enum JobKind: string
{
	case RecognizePhoto = 'recognize_photo';
	case EnrichText = 'enrich_text';
	case FindCovers = 'find_covers';
}
