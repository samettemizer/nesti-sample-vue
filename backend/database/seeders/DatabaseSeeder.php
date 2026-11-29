<?php

namespace Database\Seeders;

use App\Domains\Authentication\Models\Role;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\IdentityPassword;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
// Warning: php artisan db:seed TRUNCATES related application tables, including Users, and recreates sample data.
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = trim((string) env('SEED_ADMIN_EMAIL', ''));
        $password = (string) env('SEED_ADMIN_PASSWORD', '');
        $name = trim((string) env('SEED_ADMIN_FULL_NAME', 'Apartment Administrator'));
        $identity = app(IdentityPassword::class);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 256) {
            throw new RuntimeException('Set SEED_ADMIN_EMAIL to a valid administrator email.');
        }
        if ($name === '' || mb_strlen($name) > 160 || $identity->errors($password) !== []) {
            throw new RuntimeException('Invalid administrator name or SEED_ADMIN_PASSWORD (minimum 10 characters with uppercase, lowercase and digit).');
        }

        DB::transaction(function () use ($email, $password, $name, $identity): void {
            DB::statement(<<<'SQL'
                TRUNCATE TABLE "Apartments", "Roles", "Users", "ApartmentExpenseSettings", "Announcements",
                    "Members", "RoleClaims", "ApartmentUsers", "RefreshTokens", "UserClaims",
                    "UserLogins", "UserRoles", "UserTokens", "MemberBalanceItems",
                    "MemberBalances", "Transactions", "personal_access_tokens"
                RESTART IDENTITY
                SQL);

            foreach ([
                'Admin' => 'Apartment administrator with full access',
                'AssistantAdmin' => 'Member and announcement management',
                'Auditor' => 'Read-only access',
                'Treasurer' => 'Transaction and accrual management',
            ] as $roleName => $description) {
                Role::create([
                    'Id' => (string) Str::uuid(), 'Name' => $roleName, 'NormalizedName' => mb_strtoupper($roleName),
                    'Description' => $description, 'ConcurrencyStamp' => (string) Str::uuid(),
                ]);
            }

            $admin = User::create([
                'Id' => (string) Str::uuid(), 'FullName' => $name, 'IsActive' => true,
                'CreatedAt' => now(), 'CreatedByUserId' => null,
                'UserName' => $email, 'NormalizedUserName' => mb_strtoupper($email),
                'Email' => $email, 'NormalizedEmail' => mb_strtoupper($email), 'EmailConfirmed' => true,
                'PasswordHash' => $identity->hash($password),
                'SecurityStamp' => (string) Str::uuid(), 'ConcurrencyStamp' => (string) Str::uuid(),
                'PhoneNumber' => null, 'PhoneNumberConfirmed' => false, 'TwoFactorEnabled' => false,
                'LockoutEnd' => null, 'LockoutEnabled' => true, 'AccessFailedCount' => 0,
            ]);

            $admin->roles()->attach(Role::where('NormalizedName', 'ADMIN')->value('Id'));

            $this->call([
                ApartmentsSeeder::class,
                ApartmentUsersSeeder::class,
                MembersSeeder::class,
                TransactionsSeeder::class,
            ]);
        });
    }
}
