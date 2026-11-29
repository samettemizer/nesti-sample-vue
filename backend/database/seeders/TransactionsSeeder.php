<?php

namespace Database\Seeders;

use App\Domains\Apartments\Models\Apartment;
use App\Domains\Members\Models\Member;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use App\Domains\Transactions\Models\Transaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransactionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $apartment = Apartment::findOrFail(ApartmentsSeeder::ID);
            foreach (MembersSeeder::IDS as $index => $id) {
                $member = Member::where('ApartmentId', $apartment->Id)->whereKey($id)->lockForUpdate()->firstOrFail();
                foreach ([TransactionDirection::Accrual, TransactionDirection::Payment] as $position => $direction) {
                    $assessment = $direction === TransactionDirection::Accrual;
                    Transaction::firstOrCreate(['Id' => sprintf('30000000-0000-4000-8000-%012d', $index * 2 + $position + 1)], [
                        'ApartmentId' => $apartment->Id, 'MemberId' => $member->Id,
                        'ExpenseType' => ExpenseType::Dues, 'Direction' => $direction,
                        'Amount' => $assessment ? '1000.00' : ($index === 0 ? '400.00' : '1200.00'),
                        'PeriodYear' => $assessment ? 2026 : null, 'PeriodMonth' => $assessment ? 10 : null,
                        'DueDate' => $assessment ? '2026-10-15' : null,
                        'Description' => 'Sample dues '.($assessment ? 'accrual' : 'payment'),
                        'TransactionDate' => $assessment ? '2026-10-01' : '2026-10-05',
                        'RecordedAt' => now(), 'CreatedByUserId' => $apartment->CreatedByUserId,
                    ]);
                }
            }
            $this->call(MemberBalancesSeeder::class);
        });
    }
}
