<?php

namespace App\Domains\Authentication\Models;

use App\Domains\Apartments\Models\Apartment;
use App\Domains\PanelUsers\Observers\PanelUserObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[ObservedBy(PanelUserObserver::class)]
class User extends Authenticatable
{
    use HasApiTokens;

    /** @var array{roles: list<string>, apartmentIds: list<string>}|null Validated creation-only context, not database attributes. */
    public ?array $initialPanelAssignments = null;

    protected $table = 'Users';
    protected $primaryKey = 'Id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['PasswordHash', 'SecurityStamp', 'ConcurrencyStamp'];
    protected $casts = ['IsActive' => 'boolean', 'EmailConfirmed' => 'boolean', 'LockoutEnabled' => 'boolean', 'AccessFailedCount' => 'integer', 'CreatedAt' => 'immutable_datetime', 'LockoutEnd' => 'immutable_datetime'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'UserRoles', 'UserId', 'RoleId', 'Id', 'Id');
    }

    public function apartments(): BelongsToMany
    {
        return $this->belongsToMany(Apartment::class, 'ApartmentUsers', 'UserId', 'ApartmentId', 'Id', 'Id')->withPivot('AddedAt');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('Users.IsActive', true);
    }
}
