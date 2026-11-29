<?php

namespace App\Domains\Transactions\Models;

use App\Domains\Transactions\Enums\ExpenseType;
use Illuminate\Database\Eloquent\Relations\Pivot;

class MemberBalanceItem extends Pivot
{
    protected $table = 'MemberBalanceItems';
    protected $primaryKey = null;
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $foreignKey = 'MemberId';
    protected $relatedKey = 'ExpenseType';

    protected function casts(): array
    {
        return ['ExpenseType' => ExpenseType::class,
            'AccrualTotal' => 'decimal:2', 'PaymentTotal' => 'decimal:2', 'Balance' => 'decimal:2'];
    }
}
