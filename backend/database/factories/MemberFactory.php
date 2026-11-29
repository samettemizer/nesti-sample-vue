<?php

namespace Database\Factories;

use App\Domains\Members\Enums\ResidentType;
use App\Domains\Members\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Member> */
class MemberFactory extends Factory
{
    protected $model = Member::class;

    public function definition(): array
    {
        return [
            'Id' => (string) Str::uuid(), 'ApartmentId' => ApartmentFactory::new(),
            'FirstName' => fake()->firstName(), 'LastName' => fake()->lastName(),
            'UnitNumber' => (string) fake()->numberBetween(1, 999),
            'PhoneNumber' => fake()->unique()->numerify('5#########'), 'ResidentType' => ResidentType::Owner,
            'OwnerFullName' => null, 'OwnerPhoneNumber' => null, 'Email' => null,
            'PasswordHash' => null, 'IsActive' => true, 'Notes' => null,
            'CreatedAt' => now(), 'UpdatedAt' => null,
        ];
    }
}
