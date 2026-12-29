<?php

namespace App\Enums;

enum AdjustmentReason: string
{
    case OpeningStock = 'opening_stock';
    case Damaged = 'damaged';
    case Lost = 'lost';
    case Found = 'found';
    case CountCorrection = 'count_correction';
}
