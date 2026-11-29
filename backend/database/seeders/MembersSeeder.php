<?php

namespace Database\Seeders;

use App\Domains\Apartments\Models\Apartment;
use App\Domains\Members\Enums\ResidentType;
use App\Domains\Members\Models\Member;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MembersSeeder extends Seeder
{
    public const IDS = [
        '20000000-0000-4000-8000-000000000001',
        '20000000-0000-4000-8000-000000000002',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $apartment = Apartment::findOrFail(ApartmentsSeeder::ID);
            foreach (self::IDS as $index => $id) {
                Member::firstOrCreate(['Id' => $id], [
                    'ApartmentId' => $apartment->Id, 'FirstName' => $index === 0 ? 'Alex' : 'Emma', 'LastName' => 'Example',
                    'UnitNumber' => (string) ($index + 1), 'PhoneNumber' => '500000000'.($index + 1),
                    'ResidentType' => $index === 0 ? ResidentType::Owner : ResidentType::Tenant,
                    'OwnerFullName' => $index === 0 ? null : 'John Example',
                    'OwnerPhoneNumber' => $index === 0 ? null : '5000000003',
                    'Email' => null, 'PasswordHash' => null, 'IsActive' => true,
                    'Notes' => 'Sample seed record', 'CreatedAt' => now(), 'UpdatedAt' => null,
                ]);
            }
        });
    }
}
