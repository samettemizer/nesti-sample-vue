<?php

namespace App\Domains\Apartments\Enums;

enum Currency: string
{
    case UsDollar = 'USD';
    case Euro = 'EUR';
    case TurkishLira = 'TRY';
    case PoundSterling = 'GBP';
}
