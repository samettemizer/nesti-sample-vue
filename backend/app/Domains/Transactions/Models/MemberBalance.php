<?php

namespace App\Domains\Transactions\Models;

use Illuminate\Database\Eloquent\Model;

class MemberBalance extends Model
{
    protected $table = 'MemberBalances';
    protected $primaryKey = 'MemberId';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['AccrualTotal' => 'decimal:2', 'PaymentTotal' => 'decimal:2', 'Balance' => 'decimal:2'];
    }
}
