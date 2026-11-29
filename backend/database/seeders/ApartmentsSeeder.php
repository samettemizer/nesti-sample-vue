<?php

namespace Database\Seeders;

use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Apartments\Models\Apartment;
use App\Domains\Authentication\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ApartmentsSeeder extends Seeder
{
    public const ID = '10000000-0000-4000-8000-000000000001';
    public const ID2 = '10000000-0000-4000-8000-000000000002';

    public function run(): void
    {
        DB::transaction(function (): void {
            if (Apartment::whereKey(self::ID)->exists()) {
                return;
            }
            $admin = User::where('NormalizedEmail', mb_strtoupper(trim((string) env('SEED_ADMIN_EMAIL', ''))))
                ->where('IsActive', true)->whereHas('roles', fn ($query) => $query->where('NormalizedName', 'ADMIN'))->firstOrFail();
            $apartment = new Apartment([
                'Id' => self::ID, 'Name' => 'Sample Apartments', 'Address' => 'Sample District, Istanbul',
                'HeatingType' => HeatingType::CentralHeating, 'WhatsAppNumber' => null, 'PaymentDueDay' => 15,
                'IsActive' => true, 'CreatedAt' => now(), 'CreatedByUserId' => $admin->Id,
            ]);
            $apartment->initialExpenseAmounts = ['dues' => '1000.00'];
            $apartment->save();

            $apartment = new Apartment([
                'Id' => self::ID2, 'Name' => 'Example Apartments', 'Address' => 'Example District, Istanbul',
                'HeatingType' => HeatingType::IndividualBoiler, 'WhatsAppNumber' => null, 'PaymentDueDay' => 20,
                'IsActive' => true, 'CreatedAt' => now(), 'CreatedByUserId' => $admin->Id,
            ]);
            $apartment->initialExpenseAmounts = ['dues' => '500.00'];
            $apartment->save();
        });
    }
}
