<?php

namespace App\Domains\Apartments\Enums;

enum HeatingType: string
{
    case CentralHeating = 'CentralHeating';
    case IndividualBoiler = 'IndividualBoiler';
}
