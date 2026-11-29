<?php

namespace App\Domains\Members\Models;

use App\Domains\Members\Enums\ResidentType;
use App\Domains\Members\Observers\MemberObserver;
use App\Domains\Transactions\Models\MemberBalance;
use App\Domains\Transactions\Models\MemberBalanceItem;
use App\Domains\Transactions\Models\Transaction;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy(MemberObserver::class)]
class Member extends Model
{
    protected $table = 'Members';
    protected $primaryKey = 'Id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['PasswordHash'];

    protected function casts(): array
    {
        return ['ResidentType' => ResidentType::class, 'IsActive' => 'boolean', 'CreatedAt' => 'immutable_datetime', 'UpdatedAt' => 'immutable_datetime'];
    }

    public function balance(): HasOne
    {
        return $this->hasOne(MemberBalance::class, 'MemberId', 'Id');
    }

    public function balanceItems(): HasMany
    {
        return $this->hasMany(MemberBalanceItem::class, 'MemberId', 'Id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'MemberId', 'Id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('Members.IsActive', true);
    }

    public function scopeForApartment(Builder $query, string $apartmentId): Builder
    {
        return $query->where('Members.ApartmentId', $apartmentId);
    }
}
