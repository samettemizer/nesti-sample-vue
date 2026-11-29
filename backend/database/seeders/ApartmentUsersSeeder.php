<?php

namespace Database\Seeders;

use App\Domains\Apartments\Models\Apartment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ApartmentUsersSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $apartment = Apartment::whereKey(ApartmentsSeeder::ID)->lockForUpdate()->firstOrFail();
            $assignment = ['ApartmentId' => $apartment->Id, 'UserId' => $apartment->CreatedByUserId];
            if (! DB::table('ApartmentUsers')->where($assignment)->exists()) {
                DB::table('ApartmentUsers')->insert($assignment + ['AddedAt' => now()]);
            }
        });
    }
}
