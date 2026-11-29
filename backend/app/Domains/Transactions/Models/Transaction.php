<?php

namespace App\Domains\Transactions\Models;

use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $table = 'Transactions';
    protected $primaryKey = 'Id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['ExpenseType' => ExpenseType::class, 'Direction' => TransactionDirection::class,
            'Amount' => 'decimal:2', 'PeriodYear' => 'integer', 'PeriodMonth' => 'integer'];
    }

    public function scopeForApartment(Builder $query, string $apartmentId): Builder
    {
        return $query->where('Transactions.ApartmentId', $apartmentId);
    }

    public function scopeAssessmentsForPeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->where('Transactions.Direction', TransactionDirection::Accrual->value)
            ->where('Transactions.PeriodYear', $year)->where('Transactions.PeriodMonth', $month);
    }

    public function scopeRecentFirst(Builder $query): Builder
    {
        return $query->orderByDesc('Transactions.TransactionDate')->orderByDesc('Transactions.RecordedAt');
    }
}
