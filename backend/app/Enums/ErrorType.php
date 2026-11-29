<?php

namespace App\Enums;

enum ErrorType: int
{
    case Validation = 1;
    case NotFound = 2;
    case Conflict = 3;
    case Unauthorized = 4;
    case Forbidden = 5;
    case BusinessRule = 6;

    public function status(): int
    {
        return match ($this) {
            self::Validation => 400,
            self::NotFound => 404,
            self::Conflict => 409,
            self::Unauthorized => 401,
            self::Forbidden => 403,
            self::BusinessRule => 422,
        };
    }
}
