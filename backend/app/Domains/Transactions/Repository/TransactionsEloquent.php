<?php

namespace App\Domains\Transactions\Repository;

use App\Domains\Apartments\Models\Apartment;
use App\Domains\Apartments\Models\ApartmentExpenseSetting;
use App\Domains\Members\Models\Member;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\RepositoryContract\TransactionsRepository;
use App\Domains\Transactions\Services\BalanceService;
use App\Enums\ErrorType;
use App\Support\Api;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionsEloquent implements TransactionsRepository
{
    public function __construct(private readonly BalanceService $balances) {}

    public function createTransaction(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);

        try {
            return DB::transaction(function () use ($actorId, $input): array {
                $member = Member::whereKey($input['memberId'])
                    ->forApartment($input['apartmentId'])->lockForUpdate()->first();
                if ($member === null) {
                    Api::fail(ErrorType::NotFound, 'member.not_found', 'Record not found', 'The member record was not found in this apartment.');
                }
                if ($input['direction'] === TransactionDirection::Accrual->value && $this->periodExists($input)) {
                    $this->duplicatePeriod($input);
                }

                $today = now('UTC')->toDateString();
                $movement = $this->insertMovement($actorId, $input + ['transactionDate' => $today]);
                $balance = $this->balances->recalculate($member->Id, $input['apartmentId']);

                return Api::clean([
                    'transactionId' => $movement->Id, 'memberId' => $member->Id,
                    'fullName' => $member->FirstName.' '.$member->LastName, 'unitNumber' => $member->UnitNumber,
                    'expenseType' => $movement->ExpenseType->value, 'direction' => $movement->Direction->value, 'amount' => (float) $movement->Amount,
                    'transactionDate' => $movement->TransactionDate, 'dueDate' => $movement->DueDate,
                    'newBalance' => (float) $balance, 'balanceStatus' => Api::state($balance),
                    'isOverdue' => $movement->DueDate !== null && $movement->DueDate <= $today && bccomp($balance, '0', 2) > 0,
                ]);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505' && str_contains($exception->getMessage(), 'IX_Transactions_Accrual_Unique')) {
                $this->duplicatePeriod($input);
            }
            throw $exception;
        }
    }

    public function listTransactions(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $query = Transaction::forApartment($input['apartmentId']);
        foreach (['memberId', 'expenseType', 'direction', 'periodYear', 'periodMonth'] as $field) {
            if (isset($input[$field])) {
                $query->where('Transactions.'.ucfirst($field), $input[$field]);
            }
        }
        if (isset($input['startDate'])) {
            $query->where('Transactions.TransactionDate', '>=', $input['startDate']);
        }
        if (isset($input['endDate'])) {
            $query->where('Transactions.TransactionDate', '<=', $input['endDate']);
        }
        $summary = (clone $query)->selectRaw('COUNT(*) AS count')
            ->selectRaw('COALESCE(SUM(CASE WHEN "Transactions"."Direction" = ? THEN "Transactions"."Amount" ELSE 0 END), 0) AS assessments', [TransactionDirection::Accrual->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN "Transactions"."Direction" = ? THEN "Transactions"."Amount" ELSE 0 END), 0) AS payments', [TransactionDirection::Payment->value])->toBase()->first();
        $page = max(1, (int) ($input['page'] ?? 1));
        $size = (int) ($input['pageSize'] ?? 25);
        $size = $size < 1 ? 25 : min(500, $size);
        $items = $query->join('Members as m', 'm.Id', '=', 'Transactions.MemberId')
            ->recentFirst()->offset(($page - 1) * $size)->limit($size)
            ->get(['Transactions.*', 'm.FirstName', 'm.LastName', 'm.UnitNumber'])->map(fn ($row) => Api::clean([
                'id' => $row->Id, 'memberId' => $row->MemberId, 'fullName' => $row->FirstName.' '.$row->LastName,
                'unitNumber' => $row->UnitNumber, 'expenseType' => $row->ExpenseType->value, 'direction' => $row->Direction->value,
                'amount' => (float) $row->Amount, 'transactionDate' => $row->TransactionDate,
                'periodYear' => $row->PeriodYear, 'periodMonth' => $row->PeriodMonth, 'dueDate' => $row->DueDate,
                'description' => $row->Description, 'recordedAt' => CarbonImmutable::parse($row->RecordedAt)->utc()->toISOString(),
            ]))->all();

        return ['page' => Api::page($items, (int) $summary->count, $input),
            'totalAccrual' => (float) $summary->assessments, 'totalPayment' => (float) $summary->payments];
    }

    public function deleteTransaction(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);

        return DB::transaction(function () use ($input): array {
            $movement = Transaction::whereKey($input['transactionId'])
                ->forApartment($input['apartmentId'])->first();
            if ($movement === null) {
                $this->movementNotFound();
            }
            Member::whereKey($movement->MemberId)->lockForUpdate()->first();
            // Recheck after the member lock: another deletion may have committed while waiting.
            $deleted = Transaction::whereKey($input['transactionId'])
                ->forApartment($input['apartmentId'])->delete();
            if ($deleted === 0) {
                $this->movementNotFound();
            }
            $balance = $this->balances->recalculate($movement->MemberId, $input['apartmentId']);

            return ['transactionId' => $input['transactionId'], 'memberId' => $movement->MemberId,
                'newBalance' => (float) $balance, 'balanceStatus' => Api::state($balance)];
        });
    }

    public function createAccrual(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);

        return DB::transaction(function () use ($actorId, $input): array {
            $apartment = Apartment::find($input['apartmentId']);
            if ($apartment === null) {
                Api::fail(ErrorType::NotFound, 'apartment.not_found', 'Record not found', 'The apartment record was not found.');
            }
            $settings = ApartmentExpenseSetting::where('ApartmentId', $input['apartmentId'])->where('IsActive', true);
            if (isset($input['expenseTypes'])) {
                $settings->whereIn('ExpenseType', array_unique($input['expenseTypes']));
            }
            $categories = array_column(ExpenseType::cases(), 'value');
            $settings = $settings->get()->sortBy(fn ($row) => array_search($row->ExpenseType->value, $categories, true));
            if ($settings->isEmpty()) {
                Api::fail(ErrorType::BusinessRule, 'accrual.no_items', 'Business rule violation', 'No active expense items were found for creating accruals in this apartment.');
            }
            $members = Member::forApartment($input['apartmentId'])->active()
                ->orderBy('Id')->lockForUpdate()->get();
            $existing = Transaction::forApartment($input['apartmentId'])
                ->assessmentsForPeriod($input['year'], $input['month'])
                ->get(['MemberId', 'ExpenseType'])->mapWithKeys(fn ($row) => [$row->MemberId.':'.$row->ExpenseType->value => true])->all();
            $date = CarbonImmutable::create($input['year'], $input['month'], 1, 0, 0, 0, 'UTC');
            $date = $date->setDay(min($apartment->PaymentDueDay, $date->daysInMonth))->toDateString();
            $summaries = [];
            $created = 0;
            $skipped = 0;
            $total = '0.00';
            $heating = $apartment->HeatingType;
            foreach ($members as $member) {
                $resident = $member->ResidentType;
                foreach ($settings as $setting) {
                    if (isset($existing[$member->Id.':'.$setting->ExpenseType->value])) {
                        $skipped++;
                        continue;
                    }
                    $amount = BalanceService::assessment($setting->ExpenseType, $heating,
                        $resident, (string) $setting->DefaultAmount, (bool) $setting->ChargeTenant);
                    if ($amount === null) {
                        $skipped++;
                        continue;
                    }
                    $this->insertMovement($actorId, [
                        'apartmentId' => $input['apartmentId'], 'memberId' => $member->Id,
                        'expenseType' => $setting->ExpenseType->value, 'direction' => TransactionDirection::Accrual->value, 'amount' => $amount,
                        'periodYear' => $input['year'], 'periodMonth' => $input['month'], 'transactionDate' => $date,
                        'dueDate' => $input['dueDate'] ?? null, 'description' => $input['description'] ?? null,
                    ]);
                    $created++;
                    $total = bcadd($total, $amount, 2);
                    $summary = $summaries[$setting->ExpenseType->value] ?? ['expenseType' => $setting->ExpenseType->value, 'recordCount' => 0, 'totalAmount' => '0.00'];
                    $summary['recordCount']++;
                    $summary['totalAmount'] = bcadd($summary['totalAmount'], $amount, 2);
                    $summaries[$setting->ExpenseType->value] = $summary;
                }
                $this->balances->recalculate($member->Id, $input['apartmentId']);
            }
            $items = [];
            foreach (ExpenseType::cases() as $category) {
                if (isset($summaries[$category->value])) {
                    $item = $summaries[$category->value];
                    $item['totalAmount'] = (float) $item['totalAmount'];
                    $items[] = $item;
                }
            }

            return ['year' => (int) $input['year'], 'month' => (int) $input['month'], 'memberCount' => $members->count(),
                'createdRecordCount' => $created, 'skippedRecordCount' => $skipped, 'totalAmount' => (float) $total, 'items' => $items];
        });
    }

    public function getOverdueBalances(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $deadlines = Transaction::select('MemberId')->selectRaw('MIN("DueDate") AS deadline')
            ->forApartment($input['apartmentId'])->where('DueDate', '<=', $today->toDateString())->groupBy('MemberId');

        return Member::query()->join('MemberBalances as b', 'b.MemberId', '=', 'Members.Id')
            ->joinSub($deadlines, 'd', 'd.MemberId', '=', 'Members.Id')->forApartment($input['apartmentId'])
            ->where('b.Balance', '>', '0')->orderBy('d.deadline')
            ->get(['Members.Id', 'Members.FirstName', 'Members.LastName', 'Members.UnitNumber', 'Members.PhoneNumber', 'b.Balance', 'd.deadline'])
            ->map(fn ($row) => ['memberId' => $row->Id, 'fullName' => $row->FirstName.' '.$row->LastName,
                'unitNumber' => $row->UnitNumber, 'phoneNumber' => $row->PhoneNumber, 'dueDate' => $row->deadline,
                'daysOverdue' => (int) CarbonImmutable::parse($row->deadline, 'UTC')->diffInDays($today), 'balance' => (float) $row->Balance])->all();
    }

    private function insertMovement(string $actorId, array $input): Transaction
    {
        return Transaction::query()->create([
            'Id' => (string) Str::uuid(), 'ApartmentId' => $input['apartmentId'], 'MemberId' => $input['memberId'],
            'ExpenseType' => $input['expenseType'], 'Direction' => $input['direction'], 'Amount' => Api::money($input['amount']),
            'PeriodYear' => $input['periodYear'] ?? null, 'PeriodMonth' => $input['periodMonth'] ?? null,
            'DueDate' => $input['dueDate'] ?? null, 'Description' => isset($input['description']) ? trim($input['description']) : null,
            'TransactionDate' => $input['transactionDate'] ?? now('UTC')->toDateString(), 'RecordedAt' => now('UTC'), 'CreatedByUserId' => $actorId,
        ]);
    }

    private function periodExists(array $input): bool
    {
        return Transaction::where('MemberId', $input['memberId'])->where('ExpenseType', $input['expenseType'])
            ->assessmentsForPeriod($input['periodYear'], $input['periodMonth'])->exists();
    }

    private function duplicatePeriod(array $input): never
    {
        $period = sprintf('%04d-%02d', $input['periodYear'], $input['periodMonth']);
        Api::fail(ErrorType::Conflict, 'transaction.accrual_exists', 'Record conflict', "An accrual for this expense item already exists for this member for the {$period} period.");
    }

    private function movementNotFound(): never
    {
        Api::fail(ErrorType::NotFound, 'transaction.not_found', 'Record not found', 'The transaction was not found in this apartment.');
    }
}
