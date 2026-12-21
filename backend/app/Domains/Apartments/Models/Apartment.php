<?php

namespace App\Domains\Apartments\Models;

use App\Domains\Apartments\Enums\Currency;
use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Apartments\Observers\ApartmentObserver;
use App\Domains\Authentication\Models\User;
use App\Domains\Members\Models\Member;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(ApartmentObserver::class)]
class Apartment extends Model
{
    use HasUuids;

    protected $table = 'Apartments';
    protected $primaryKey = 'Id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    public ?array $initialExpenseAmounts = null;
    protected $guarded = [];
    protected $attributes = ['Currency' => 'USD'];
    protected $casts = ['HeatingType' => HeatingType::class, 'Currency' => Currency::class, 'IsActive' => 'boolean', 'PaymentDueDay' => 'integer', 'CreatedAt' => 'immutable_datetime'];

    /**
     * Returns the currency code of each given apartment, keyed by apartment id.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public static function currencyCodes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return static::query()->whereKey($ids)->get(['Id', 'Currency'])
            ->mapWithKeys(fn (self $apartment) => [
                $apartment->Id => $apartment->Currency instanceof Currency
                    ? $apartment->Currency->value
                    : Currency::UsDollar->value,
            ])->all();
    }

    /** Stores the currency chosen for an apartment. */
    public static function assignCurrency(string $id, Currency $currency): void
    {
        static::query()->whereKey($id)->update(['Currency' => $currency->value]);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ApartmentUsers', 'ApartmentId', 'UserId', 'Id', 'Id');
    }

    public function scopeAccessibleTo(Builder $query, string $userId): Builder
    {
        return $query->whereHas('users', fn (Builder $users) => $users->where('Users.Id', $userId));
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'ApartmentId', 'Id');
    }

    public function expenseSettings(): HasMany
    {
        return $this->hasMany(ApartmentExpenseSetting::class, 'ApartmentId', 'Id')->orderBy('ExpenseType');
    }
}
