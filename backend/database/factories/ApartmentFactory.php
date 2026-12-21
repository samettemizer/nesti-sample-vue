<?php

namespace Database\Factories;

use App\Domains\Apartments\Enums\Currency;
use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Apartments\Models\Apartment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Apartment> */
class ApartmentFactory extends Factory
{
    protected $model = Apartment::class;

    public function definition(): array
    {
        return [
            'Id' => (string) Str::uuid(), 'Name' => fake()->company(), 'Address' => null,
            'HeatingType' => HeatingType::CentralHeating, 'WhatsAppNumber' => null, 'PaymentDueDay' => 15,
            'IsActive' => true, 'Currency' => Currency::UsDollar, 'CreatedAt' => now(), 'CreatedByUserId' => UserFactory::new(),
        ];
    }
}
