<?php

namespace App\Enums;

enum LedgerEntryType: string
{
    case Purchase = 'purchase';
    case Hold = 'hold';
    case Release = 'release';
    case Charge = 'charge';
}
