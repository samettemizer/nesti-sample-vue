<?php

namespace App\Domains\Members\Enums;

enum ResidentType: string
{
    case Owner = 'Owner';
    case Tenant = 'Tenant';
}
