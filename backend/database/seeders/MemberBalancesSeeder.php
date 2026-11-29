<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class MemberBalancesSeeder extends Seeder
{
    public function run(): void
    {
        // Category balances and member totals must come from the same ledger calculation.
        $this->call(MemberBalanceItemsSeeder::class);
    }
}
