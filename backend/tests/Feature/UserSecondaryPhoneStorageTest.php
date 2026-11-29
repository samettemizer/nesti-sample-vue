<?php

namespace Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class UserSecondaryPhoneStorageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_secondary_phone_defaults_to_null(): void
    {
        $user = UserFactory::new()->create();

        $this->assertNull($user->fresh()->secondary_phone);
        $this->assertDatabaseHas('Users', [
            'Id' => $user->Id,
            'secondary_phone' => null,
        ]);
    }

    public function test_factory_can_store_a_twenty_character_secondary_phone(): void
    {
        $phone = fake()->numerify(str_repeat('#', 20));
        $user = UserFactory::new()->create([
            'secondary_phone' => $phone,
        ]);

        $this->assertSame(20, mb_strlen($phone));
        $this->assertSame($phone, $user->fresh()->secondary_phone);
        $this->assertDatabaseHas('Users', [
            'Id' => $user->Id,
            'secondary_phone' => $phone,
        ]);
    }

    public function test_secondary_phone_can_be_cleared_without_changing_primary_phone(): void
    {
        $primary = fake()->numerify('532#######');
        $user = UserFactory::new()->create([
            'PhoneNumber' => $primary,
            'secondary_phone' => fake()->numerify('533#######'),
        ]);

        $user->secondary_phone = null;
        $user->save();

        $this->assertDatabaseHas('Users', [
            'Id' => $user->Id,
            'PhoneNumber' => $primary,
            'secondary_phone' => null,
        ]);
    }

    public function test_migration_reverses_only_the_secondary_phone_column(): void
    {
        $user = UserFactory::new()->create();
        $migration = require database_path(
            'migrations/2026_10_24_000001_add_secondary_phone_to_users_table.php'
        );

        $this->assertTrue(Schema::hasColumn('Users', 'secondary_phone'));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('Users', 'secondary_phone'));
        $this->assertTrue(Schema::hasColumn('Users', 'PhoneNumber'));
        $this->assertDatabaseHas('Users', [
            'Id' => $user->Id,
            'Email' => $user->Email,
        ]);

        $migration->up();

        $this->assertTrue(Schema::hasColumn('Users', 'secondary_phone'));
        $this->assertDatabaseHas('Users', [
            'Id' => $user->Id,
            'secondary_phone' => null,
        ]);
    }
}
