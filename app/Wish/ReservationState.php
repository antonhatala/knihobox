<?php

declare(strict_types=1);

namespace App\Wish;

enum ReservationState
{
	case Free;
	case Mine;
	case Taken;
}
