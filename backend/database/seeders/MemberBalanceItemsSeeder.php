<?php

namespace Database\Seeders;

use App\Domains\Members\Models\Member;
use App\Domains\Transactions\Services\BalanceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MemberBalanceItemsSeeder extends Seeder
{
    public function run(BalanceService $balances): void
    {
        DB::transaction(function () use ($balances): void {
            foreach (MembersSeeder::IDS as $id) {
                $member = Member::where('ApartmentId', ApartmentsSeeder::ID)->whereKey($id)->lockForUpdate()->firstOrFail();
                $balances->recalculate($member->Id, $member->ApartmentId);
            }
        });
    }
}
