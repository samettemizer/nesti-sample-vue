<?php

namespace App\Domains\Authentication\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    protected $table = 'RefreshTokens';
    protected $primaryKey = 'Id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['TokenHash'];
    protected $casts = ['ExpiresAt' => 'immutable_datetime', 'CreatedAt' => 'immutable_datetime', 'UsedAt' => 'immutable_datetime', 'RevokedAt' => 'immutable_datetime'];

    public function scopeNotRevoked(Builder $query): Builder
    {
        return $query->whereNull('RefreshTokens.RevokedAt');
    }
}
