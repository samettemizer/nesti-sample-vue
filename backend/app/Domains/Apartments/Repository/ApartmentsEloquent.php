<?php

namespace App\Domains\Apartments\Repository;

use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Apartments\Models\Apartment;
use App\Domains\Apartments\Models\ApartmentExpenseSetting;
use App\Domains\Apartments\RepositoryContract\ApartmentsRepository;
use App\Domains\Members\Models\Member;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Enums\ErrorType;
use App\Support\Api;
use Illuminate\Support\Facades\DB;

class ApartmentsEloquent implements ApartmentsRepository
{
    public function createApartment(string $actorId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $input) {
            $name = trim($input['name']);
            if (Apartment::where('Name', $name)->accessibleTo($actorId)->exists()) {
                Api::fail(ErrorType::Conflict, 'apartment.duplicate_name', 'Record conflict', 'You already have an apartment with this name.');
            }
            $now = now('UTC');
            $apartment = new Apartment([
                'Name' => $name, 'Address' => isset($input['address']) ? trim($input['address']) : null,
                'HeatingType' => $input['heatingType'], 'WhatsAppNumber' => Api::phone($input['whatsAppNumber'] ?? null),
                'PaymentDueDay' => $input['paymentDueDay'], 'IsActive' => true,
                'CreatedAt' => $now, 'CreatedByUserId' => $actorId,
            ]);
            $apartment->initialExpenseAmounts = $input['expenseAmounts'] ?? [];
            $apartment->save();
            return ['id' => $apartment->Id, 'name' => $apartment->Name, 'heatingType' => $apartment->HeatingType->value,
                'paymentDueDay' => $apartment->PaymentDueDay, 'createdAt' => $apartment->CreatedAt->utc()->toISOString()];
        });
    }

    public function listApartments(string $actorId, array $input): array
    {
        return $this->summaryQuery()->accessibleTo($actorId)
            ->orderBy('Name')->get()->map(fn (Apartment $apartment) => Api::clean($this->summary($apartment) + ['totalCredit' => (float) $apartment->credit]))->all();
    }

    public function getApartment(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $apartment = $this->summaryQuery()->with('expenseSettings')->find($input['apartmentId']);
        $this->requireApartment($apartment);
        return Api::clean($this->summary($apartment) + [
            'createdAt' => $apartment->CreatedAt->utc()->toISOString(),
            'expenseSettings' => $this->settings($apartment, false),
        ]);
    }

    public function updateApartment(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        return DB::transaction(function () use ($input) {
            $apartment = Apartment::lockForUpdate()->find($input['apartmentId']);
            $this->requireApartment($apartment);
            $apartment->fill([
                'Name' => trim($input['name']), 'Address' => isset($input['address']) ? trim($input['address']) : null,
                'HeatingType' => $input['heatingType'], 'WhatsAppNumber' => Api::phone($input['whatsAppNumber'] ?? null),
                'PaymentDueDay' => $input['paymentDueDay'], 'IsActive' => $input['isActive'] ?? false,
            ])->save();
            $zeroed = false;
            if ($apartment->HeatingType === HeatingType::IndividualBoiler) {
                $zeroed = $apartment->expenseSettings()->where('ExpenseType', ExpenseType::Fuel->value)->where('DefaultAmount', '<>', 0)
                    ->update(['DefaultAmount' => '0.00', 'UpdatedAt' => now('UTC')]) > 0;
            }
            return Api::clean(['id' => $apartment->Id, 'name' => $apartment->Name, 'heatingType' => $apartment->HeatingType->value,
                'whatsAppNumber' => $apartment->WhatsAppNumber, 'paymentDueDay' => $apartment->PaymentDueDay,
                'isActive' => $apartment->IsActive, 'fuelAmountReset' => $zeroed]);
        });
    }

    public function getExpenseSettings(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        $apartment = Apartment::with('expenseSettings')->find($input['apartmentId']);
        $this->requireApartment($apartment);
        return ['apartmentId' => $apartment->Id, 'heatingType' => $apartment->HeatingType->value, 'items' => $this->settings($apartment)];
    }

    public function updateExpenseSettings(string $actorId, array $input): array
    {
        Api::access($actorId, $input['apartmentId']);
        return DB::transaction(function () use ($actorId, $input) {
            $apartment = Apartment::lockForUpdate()->find($input['apartmentId']);
            $this->requireApartment($apartment);
            $now = now('UTC');
            foreach ($input['items'] as $item) {
                ApartmentExpenseSetting::updateOrCreate(['ApartmentId' => $apartment->Id, 'ExpenseType' => $item['expenseType']], [
                    'DefaultAmount' => $item['expenseType'] === ExpenseType::Fuel->value && $apartment->HeatingType === HeatingType::IndividualBoiler ? '0.00' : Api::money($item['defaultAmount'] ?? 0),
                    'ChargeTenant' => $item['chargeTenant'] ?? false,
                    'IsActive' => $item['isActive'] ?? false, 'UpdatedAt' => $now,
                ]);
            }
            return $this->getExpenseSettings($actorId, $input);
        });
    }

    private function requireApartment(?Apartment $apartment): void
    {
        if ($apartment === null) {
            Api::fail(ErrorType::NotFound, 'apartment.not_found', 'Record not found', 'Apartment record not found.');
        }
    }

    private function summaryQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return Apartment::query()->select('Apartments.*')
            ->withCount(['members as memberCount' => fn ($query) => $query->active()])
            ->selectSub(Member::query()->join('MemberBalances', 'Members.Id', '=', 'MemberBalances.MemberId')
                ->selectRaw('COALESCE(SUM("MemberBalances"."Balance"), 0)')->whereColumn('Members.ApartmentId', 'Apartments.Id')->where('MemberBalances.Balance', '>', 0), 'debt')
            ->selectSub(Member::query()->join('MemberBalances', 'Members.Id', '=', 'MemberBalances.MemberId')
                ->selectRaw('-COALESCE(SUM("MemberBalances"."Balance"), 0)')->whereColumn('Members.ApartmentId', 'Apartments.Id')->where('MemberBalances.Balance', '<', 0), 'credit');
    }

    private function summary(Apartment $apartment): array
    {
        return ['id' => $apartment->Id, 'name' => $apartment->Name, 'address' => $apartment->Address,
            'heatingType' => $apartment->HeatingType->value, 'whatsAppNumber' => $apartment->WhatsAppNumber,
            'paymentDueDay' => $apartment->PaymentDueDay, 'isActive' => $apartment->IsActive,
            'memberCount' => (int) $apartment->memberCount, 'totalDebt' => (float) $apartment->debt];
    }

    private function settings(Apartment $apartment, bool $timestamps = true): array
    {
        return $apartment->expenseSettings->map(function (ApartmentExpenseSetting $item) use ($timestamps) {
            $row = ['expenseType' => $item->ExpenseType->value, 'defaultAmount' => (float) $item->DefaultAmount,
                'chargeTenant' => $item->ChargeTenant, 'isActive' => $item->IsActive];
            if ($timestamps) {
                $row['updatedAt'] = $item->UpdatedAt->utc()->toISOString();
            }
            return $row;
        })->all();
    }
}
