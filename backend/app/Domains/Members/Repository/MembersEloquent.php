<?php

namespace App\Domains\Members\Repository;

use App\Domains\Apartments\Models\Apartment;
use App\Domains\Members\Models\Member;
use App\Domains\Members\RepositoryContract\MembersRepository;
use App\Domains\Transactions\Enums\BalanceStatus;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use App\Enums\ErrorType;
use App\Support\Api;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MembersEloquent implements MembersRepository
{
    public function createMember(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $attributes = $this->profile($input);
        $this->assertPhoneAvailable($input['apartmentId'], $attributes['PhoneNumber']);
        try {
            $member = DB::transaction(function () use ($input, $attributes) {
                $now = CarbonImmutable::now('UTC');
                return Member::create($attributes + [
                    'Id' => (string) Str::uuid7(), 'ApartmentId' => $input['apartmentId'],
                    'IsActive' => true, 'CreatedAt' => $now,
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->phoneConflict($exception);
        }
        return $this->profileResponse($member) + ['createdAt' => $member->CreatedAt->utc()->toISOString()];
    }

    public function updateMember(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $attributes = $this->profile($input);
        $member = $this->member($input);
        $this->assertPhoneAvailable($input['apartmentId'], $attributes['PhoneNumber'], $member->Id);
        try {
            $member->fill($attributes + ['IsActive' => $input['isActive'] ?? false, 'UpdatedAt' => CarbonImmutable::now('UTC')])->save();
        } catch (UniqueConstraintViolationException $exception) {
            $this->phoneConflict($exception);
        }
        return Api::clean($this->profileResponse($member) + [
            'ownerFullName' => $member->OwnerFullName, 'ownerPhoneNumber' => $member->OwnerPhoneNumber,
            'email' => $member->Email, 'updatedAt' => $member->UpdatedAt?->utc()->toISOString(),
        ]);
    }

    public function deactivateMember(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $member = $this->member($input);
        if ($member->IsActive) {
            $member->fill(['IsActive' => false, 'UpdatedAt' => CarbonImmutable::now('UTC')])->save();
        }
        return ['id' => $member->Id, 'isActive' => false];
    }

    public function listMembers(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $query = $this->filtered($input);
        $summary = (clone $query)->selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN b."Balance" > 0 THEN b."Balance" ELSE 0 END), 0) AS debt, COALESCE(SUM(CASE WHEN b."Balance" < 0 THEN -b."Balance" ELSE 0 END), 0) AS credit, COALESCE(SUM(CASE WHEN b."Balance" > 0 THEN 1 ELSE 0 END), 0) AS debtors, COALESCE(SUM(CASE WHEN b."Balance" < 0 THEN 1 ELSE 0 END), 0) AS creditors')->first();
        $page = max(1, (int) ($input['page'] ?? 1));
        $size = (int) ($input['pageSize'] ?? 25);
        $size = $size <= 0 ? 25 : min($size, 500);
        $rows = $this->selectBalances($this->sorted($query, $input))->offset(($page - 1) * $size)->limit($size)->get()
            ->map(fn ($row) => $this->row($row))->all();
        return [
            'page' => Api::page($rows, (int) $summary->total, $input),
            'totalDebt' => (float) $summary->debt, 'totalCredit' => (float) $summary->credit,
            'debtorCount' => (int) $summary->debtors, 'creditorCount' => (int) $summary->creditors,
        ];
    }

    public function exportMembers(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $format = strtolower(trim($input['format'] ?? '')) ?: 'xlsx';
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            Api::fail(ErrorType::Validation, 'export.invalid_format', 'Invalid request', 'Export format must be xlsx or pdf.');
        }
        $name = Apartment::whereKey($input['apartmentId'])->value('Name');
        if ($name === null) {
            Api::fail(ErrorType::NotFound, 'apartment.not_found', 'Record not found', 'Apartment record not found.');
        }
        $rows = $this->selectBalances($this->sorted($this->filtered($input), $input))->limit(5000)->get()
            ->map(fn ($row) => $this->row($row))->all();
        return ['apartmentName' => $name, 'format' => $format, 'rows' => $rows];
    }

    public function getMember(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $raw = $this->selectBalances($this->filtered(['apartmentId' => $input['apartmentId']]))->where('Members.Id', $input['memberId'])->first();
        if ($raw === null) {
            Api::fail(ErrorType::NotFound, 'member.not_found', 'Record not found', 'Member record not found.');
        }
        $member = new Member(['Id' => $raw->Id]);
        $items = $member->balanceItems()->orderBy('ExpenseType')->get()
            ->map(fn ($item) => ['expenseType' => $item->ExpenseType->value, 'accrualTotal' => (float) $item->AccrualTotal, 'paymentTotal' => (float) $item->PaymentTotal, 'balance' => (float) $item->Balance])->all();
        $movements = $member->transactions()->recentFirst()->limit(10)->get()
            ->map(fn ($item) => Api::clean([
                'transactionDate' => $item->TransactionDate, 'expenseType' => $item->ExpenseType->value, 'direction' => $item->Direction->value, 'amount' => (float) $item->Amount,
                'periodYear' => $item->PeriodYear === null ? null : (int) $item->PeriodYear, 'periodMonth' => $item->PeriodMonth === null ? null : (int) $item->PeriodMonth,
                'dueDate' => $item->DueDate, 'description' => $item->Description,
            ]))->all();
        return Api::clean($this->row($raw) + [
            'apartmentId' => $raw->ApartmentId, 'ownerPhoneNumber' => $raw->OwnerPhoneNumber,
            'email' => $raw->Email, 'notes' => $raw->Notes,
            'createdAt' => CarbonImmutable::parse($raw->CreatedAt)->utc()->toISOString(),
            'updatedAt' => $raw->UpdatedAt === null ? null : CarbonImmutable::parse($raw->UpdatedAt)->utc()->toISOString(),
            'items' => $items, 'recentTransactions' => $movements,
        ]);
    }

    private function filtered(array $input): Builder
    {
        $query = Member::query()->leftJoin('MemberBalances as b', 'Members.Id', '=', 'b.MemberId')->forApartment($input['apartmentId']);
        $search = trim($input['search'] ?? '');
        if ($search !== '') {
            $query->where(function (EloquentBuilder $query) use ($search) {
                $pattern = '%'.$search.'%';
                foreach (['FirstName', 'LastName', 'UnitNumber', 'PhoneNumber'] as $column) {
                    $query->orWhere('Members.'.$column, 'ilike', $pattern);
                }
                $query->orWhereRaw('("Members"."FirstName" || \' \' || "Members"."LastName") ILIKE ?', [$pattern]);
            });
        }
        if (isset($input['residentType'])) {
            $query->where('Members.ResidentType', $input['residentType']);
        }
        if (filter_var($input['activeOnly'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->active();
        }
        $operator = match ($input['balanceStatus'] ?? null) {
            BalanceStatus::InDebt->value => '>', BalanceStatus::InCredit->value => '<', BalanceStatus::Balanced->value => '=', default => null,
        };
        if ($operator !== null) {
            $query->whereRaw('COALESCE(b."Balance", 0) '.$operator.' 0');
        }
        // Reporting/export projections need scalar rows, not thousands of hydrated models.
        return $query->toBase();
    }

    private function sorted(Builder $query, array $input): Builder
    {
        $direction = strtolower($input['sortDirection'] ?? '') === 'desc' ? 'desc' : 'asc';
        match (strtolower(trim($input['sortBy'] ?? ''))) {
            'fullname' => $query->orderBy('Members.FirstName', $direction)->orderBy('Members.LastName', $direction),
            'balance' => $query->orderByRaw('COALESCE(b."Balance", 0) '.$direction),
            'createdat' => $query->orderBy('Members.CreatedAt', $direction),
            default => $query->orderBy('Members.UnitNumber', $direction)->orderBy('Members.FirstName', $direction),
        };
        return $query->orderBy('Members.Id');
    }

    private function selectBalances(Builder $query): Builder
    {
        return $query->select('Members.*')->selectRaw('COALESCE(b."AccrualTotal", 0) AS "AccrualTotal", COALESCE(b."PaymentTotal", 0) AS "PaymentTotal", COALESCE(b."Balance", 0) AS "Balance", b."EarliestDueDate"');
    }

    private function row(object $row): array
    {
        return Api::clean([
            'id' => $row->Id, 'firstName' => $row->FirstName, 'lastName' => $row->LastName,
            'fullName' => $row->FirstName.' '.$row->LastName, 'unitNumber' => $row->UnitNumber,
            'phoneNumber' => $row->PhoneNumber, 'residentType' => $row->ResidentType,
            'ownerFullName' => $row->OwnerFullName, 'isActive' => (bool) $row->IsActive,
            'accrualTotal' => (float) $row->AccrualTotal, 'paymentTotal' => (float) $row->PaymentTotal,
            'balance' => (float) $row->Balance, 'balanceStatus' => Api::state((string) $row->Balance),
            'earliestDueDate' => $row->EarliestDueDate,
            'isOverdue' => $row->EarliestDueDate !== null && bccomp((string) $row->Balance, '0', 2) > 0 && $row->EarliestDueDate <= CarbonImmutable::now('UTC')->toDateString(),
        ]);
    }

    private function member(array $input): Member
    {
        return Member::forApartment($input['apartmentId'])->whereKey($input['memberId'])->first()
            ?? Api::fail(ErrorType::NotFound, 'member.not_found', 'Record not found', 'Member record not found.');
    }

    private function profile(array $input): array
    {
        $phone = Api::phone($input['phoneNumber']);
        if ($phone === null) {
            Api::fail(ErrorType::Validation, 'member.invalid_phone', 'Invalid request', 'Mobile phone must contain 10 digits without a leading zero.');
        }
        $attributes = ['PhoneNumber' => $phone, 'ResidentType' => $input['residentType'], 'OwnerPhoneNumber' => Api::phone($input['ownerPhoneNumber'] ?? null)];
        foreach (['firstName', 'lastName', 'unitNumber', 'ownerFullName', 'email', 'notes'] as $key) {
            $attributes[ucfirst($key)] = isset($input[$key]) ? trim($input[$key]) : null;
        }
        return $attributes;
    }

    private function assertPhoneAvailable(string $apartmentId, string $phone, ?string $except = null): void
    {
        $query = Member::forApartment($apartmentId)->where('PhoneNumber', $phone);
        if ($except !== null) {
            $query->where('Id', '!=', $except);
        }
        if ($query->exists()) {
            Api::fail(ErrorType::Conflict, 'member.phone_registered', 'Record conflict', 'This mobile phone is registered to another member in this apartment.');
        }
    }

    private function phoneConflict(UniqueConstraintViolationException $exception): never
    {
        if (!str_contains($exception->getMessage(), 'IX_Members_ApartmentId_PhoneNumber')) {
            throw $exception;
        }
        Api::fail(ErrorType::Conflict, 'member.phone_registered', 'Record conflict', 'This mobile phone is registered to another member in this apartment.');
    }

    private function profileResponse(Member $member): array
    {
        return ['id' => $member->Id, 'firstName' => $member->FirstName, 'lastName' => $member->LastName, 'unitNumber' => $member->UnitNumber,
            'phoneNumber' => $member->PhoneNumber, 'residentType' => $member->ResidentType->value, 'isActive' => $member->IsActive];
    }
}
