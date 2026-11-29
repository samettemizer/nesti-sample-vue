<?php

namespace Database\Factories;

use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\IdentityPassword;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        $email = fake()->unique()->safeEmail();

        return [
            'Id' => (string) Str::uuid(),
            'FullName' => fake()->name(),
            'IsActive' => true,
            'CreatedAt' => now(),
            'CreatedByUserId' => null,
            'UserName' => $email,
            'NormalizedUserName' => mb_strtoupper($email),
            'Email' => $email,
            'NormalizedEmail' => mb_strtoupper($email),
            'EmailConfirmed' => true,
            'PasswordHash' => static::$password ??= app(IdentityPassword::class)->hash('TestPassword123!'),
            'SecurityStamp' => (string) Str::uuid(),
            'ConcurrencyStamp' => (string) Str::uuid(),
            'PhoneNumber' => null,
            'secondary_phone' => null,
            'PhoneNumberConfirmed' => false,
            'TwoFactorEnabled' => false,
            'LockoutEnd' => null,
            'LockoutEnabled' => true,
            'AccessFailedCount' => 0,
        ];
    }
}
