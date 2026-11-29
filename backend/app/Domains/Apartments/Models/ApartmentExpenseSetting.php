<?php

namespace App\Domains\Apartments\Models;

use App\Domains\Apartments\Observers\ApartmentExpenseSettingObserver;
use App\Domains\Transactions\Enums\ExpenseType;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(ApartmentExpenseSettingObserver::class)]
class ApartmentExpenseSetting extends Model
{
    use HasUuids;

    protected $table = 'ApartmentExpenseSettings';
    protected $primaryKey = 'Id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['ExpenseType' => ExpenseType::class, 'DefaultAmount' => 'decimal:2', 'ChargeTenant' => 'boolean', 'IsActive' => 'boolean', 'UpdatedAt' => 'immutable_datetime'];
}
