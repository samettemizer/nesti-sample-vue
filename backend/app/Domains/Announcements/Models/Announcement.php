<?php

namespace App\Domains\Announcements\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $table = 'Announcements';
    protected $primaryKey = 'Id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['IsActive' => 'boolean', 'CreatedAt' => 'immutable_datetime'];
    }

    public function scopePublished(Builder $query): Builder
    {
        $today = now('UTC')->toDateString();

        return $query->where('IsActive', true)->where('PublishedOn', '<=', $today)
            ->where(fn (Builder $q) => $q->whereNull('ExpiresOn')->orWhere('ExpiresOn', '>=', $today));
    }
}
