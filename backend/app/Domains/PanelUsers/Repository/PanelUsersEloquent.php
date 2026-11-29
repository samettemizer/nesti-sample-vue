<?php

namespace App\Domains\PanelUsers\Repository;

use App\Domains\Authentication\Models\RefreshToken;
use App\Domains\Authentication\Models\Role;
use App\Domains\Authentication\Models\User;
use App\Domains\Authentication\Services\IdentityPassword;
use App\Domains\PanelUsers\RepositoryContract\PanelUsersRepository;
use App\Enums\ErrorType;
use App\Support\Api;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PanelUsersEloquent implements PanelUsersRepository
{
    public function __construct(private IdentityPassword $passwords) {}

    public function createUser(string $actorId, array $input): array
    {
        $email = trim($input['email']);
        return DB::transaction(function () use ($actorId, $input, $email) {
            if (User::where('NormalizedEmail', mb_strtoupper($email))->exists()) {
                Api::fail(ErrorType::Conflict, 'user.email_already_registered', 'Record conflict', 'A user with this email address already exists.');
            }
            $roles = $this->roles($input['roles']);
            $apartmentIds = array_values(array_unique(array_map('strtolower', $input['apartmentIds'])));
            $scope = $this->scope($actorId);
            if (array_diff($apartmentIds, $scope)) {
                Api::fail(ErrorType::Forbidden, 'apartment.access_denied', 'Access denied', 'You cannot create a user for an apartment you cannot access.');
            }
            $this->validatePassword($input['password'], 'user.creation_failed');
            if (!preg_match('/^[a-zA-Z0-9\-._@+]+$/D', $email)) {
                Api::fail(ErrorType::Validation, 'user.creation_failed', 'Invalid request', "Username '$email' is invalid, can only contain letters or digits.");
            }
            $user = new User([
                'Id' => (string) Str::uuid(), 'FullName' => trim($input['fullName']), 'UserName' => $email,
                'NormalizedUserName' => mb_strtoupper($email), 'Email' => $email, 'NormalizedEmail' => mb_strtoupper($email),
                'EmailConfirmed' => true, 'PasswordHash' => $this->passwords->hash($input['password']),
                'SecurityStamp' => (string) Str::uuid(), 'ConcurrencyStamp' => (string) Str::uuid(),
                'PhoneNumber' => null, 'PhoneNumberConfirmed' => false, 'TwoFactorEnabled' => false,
                'LockoutEnd' => null, 'LockoutEnabled' => true, 'AccessFailedCount' => 0, 'IsActive' => true,
                'CreatedAt' => now(), 'CreatedByUserId' => $actorId,
            ]);
            $user->initialPanelAssignments = ['roles' => $roles, 'apartmentIds' => $apartmentIds];
            $user->save();
            return ['userId' => $user->Id, 'fullName' => $user->FullName, 'email' => $email, 'roles' => $roles, 'apartmentIds' => $apartmentIds, 'createdAt' => $user->CreatedAt->toISOString()];
        });
    }

    public function listUsers(string $actorId, array $input): array
    {
        $scope = $this->scope($actorId);
        if (isset($input['apartmentId'])) {
            Api::access($actorId, $input['apartmentId']);
            $scope = [$input['apartmentId']];
        }
        $query = User::whereHas('apartments', fn ($query) => $query->whereIn('Apartments.Id', $scope));
        if (filter_var($input['activeOnly'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->active();
        }
        if (trim($input['search'] ?? '') !== '') {
            $pattern = '%'.trim($input['search']).'%';
            $query->where(fn ($query) => $query->where('FullName', 'ilike', $pattern)->orWhere('Email', 'ilike', $pattern));
        }
        $total = $query->count();
        $page = max(1, (int) ($input['page'] ?? 1));
        $size = (int) ($input['pageSize'] ?? 25);
        $size = $size < 1 ? 25 : min(500, $size);
        $users = $query->with([
            'roles',
            'apartments' => fn ($query) => $query->whereIn('Apartments.Id', $scope)->orderBy('Apartments.Name')->select(['Apartments.Id', 'Apartments.Name']),
        ])->orderBy('FullName')->offset(($page - 1) * $size)->limit($size)->get();
        $items = $users->map(function (User $user) {
            $roles = $user->roles->pluck('Name')->all();
            sort($roles, SORT_STRING);
            return ['userId' => $user->Id, 'fullName' => $user->FullName, 'email' => $user->Email ?? '', 'isActive' => $user->IsActive,
                'createdAt' => $user->CreatedAt->toISOString(), 'roles' => $roles,
                'apartments' => $user->apartments->map(fn ($row) => ['apartmentId' => $row->Id, 'name' => $row->Name])->all()];
        })->all();
        return Api::page($items, $total, $input);
    }

    public function updateUser(string $actorId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $input) {
            $user = $this->target($actorId, $input['userId'], true);
            $active = (bool) ($input['isActive'] ?? false);
            $this->preventSelfDeactivation($actorId, $user->Id, $active);
            $roles = $this->roles($input['roles']);
            $apartmentIds = array_values(array_unique(array_map('strtolower', $input['apartmentIds'])));
            $scope = $this->scope($actorId);
            if (array_diff($apartmentIds, $scope)) {
                Api::fail(ErrorType::Forbidden, 'apartment.access_denied', 'Access denied', 'You cannot grant access to an apartment you cannot access.');
            }
            if ($user->roles()->where('Name', 'Admin')->exists() && (!$active || !in_array('Admin', $roles, true))) {
                $this->requireOtherAdmin($user->Id);
            }
            $user->FullName = trim($input['fullName']);
            $user->IsActive = $active;
            $user->ConcurrencyStamp = (string) Str::uuid();
            $user->save();
            $user->roles()->sync(Role::whereIn('Name', $roles)->pluck('Id')->all());
            $user->apartments()->wherePivotIn('ApartmentId', $scope)->wherePivotNotIn('ApartmentId', $apartmentIds)->detach();
            foreach ($apartmentIds as $id) {
                // Ignore concurrent grants without changing existing AddedAt values.
                $user->apartments()->newPivotStatement()->insertOrIgnore(['UserId' => $user->Id, 'ApartmentId' => $id, 'AddedAt' => now()]);
            }
            return ['userId' => $user->Id, 'fullName' => $user->FullName, 'email' => $user->Email ?? '', 'isActive' => $active,
                'roles' => $roles, 'apartmentIds' => $this->scope($user->Id), 'revokedTokenCount' => $active ? 0 : $this->revoke($user->Id)];
        });
    }

    public function resetPassword(string $actorId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $input) {
            $user = $this->target($actorId, $input['userId'], false);
            $this->validatePassword($input['newPassword'], 'user.password_reset_failed');
            $user->PasswordHash = $this->passwords->hash($input['newPassword']);
            $user->SecurityStamp = (string) Str::uuid();
            $user->ConcurrencyStamp = (string) Str::uuid();
            $user->save();
            return ['userId' => $user->Id, 'revokedTokenCount' => $this->revoke($user->Id)];
        });
    }

    public function deactivateUser(string $actorId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $input) {
            $user = $this->target($actorId, $input['userId'], true);
            $this->preventSelfDeactivation($actorId, $user->Id, false);
            if ($user->IsActive && $user->roles()->where('Name', 'Admin')->exists()) {
                $this->requireOtherAdmin($user->Id);
            }
            $user->IsActive = false;
            $user->ConcurrencyStamp = (string) Str::uuid();
            $user->save();
            return ['userId' => $user->Id, 'isActive' => false, 'revokedTokenCount' => $this->revoke($user->Id)];
        });
    }

    public function listRoles(string $actorId, array $input): array
    {
        return Role::orderBy('Name')->get()->map(fn (Role $role) => Api::clean(['name' => $role->Name, 'description' => $role->Description]))->all();
    }

    private function target(string $actorId, string $userId, bool $lockAdmins): User
    {
        if ($lockAdmins) {
            // Lock candidates and target together in UUID order, never target first.
            User::where(fn ($query) => $query->where('Id', $userId)->orWhereHas('roles', fn ($query) => $query->where('Roles.Name', 'Admin')))
                ->orderBy('Id')->lockForUpdate()->get(['Id']);
        }
        $user = User::whereKey($userId)->lockForUpdate()->first();
        if (!$user) {
            Api::fail(ErrorType::NotFound, 'user.not_found', 'Record not found', 'User record not found.');
        }
        if (!$user->apartments()->whereIn('Apartments.Id', $this->scope($actorId))->exists()) {
            Api::fail(ErrorType::Forbidden, 'user.access_denied', 'Access denied', 'You do not have permission to manage this user.');
        }
        return $user;
    }

    private function scope(string $userId): array
    {
        return (new User(['Id' => $userId]))->apartments()->pluck('Apartments.Id')->all();
    }

    private function roles(array $roles): array
    {
        $roles = array_values(array_unique(array_map('trim', $roles)));
        if (array_diff($roles, Role::NAMES)) {
            Api::fail(ErrorType::Validation, 'user.invalid_role', 'Invalid request', 'An undefined role was selected.');
        }
        return $roles;
    }

    private function preventSelfDeactivation(string $actorId, string $userId, bool $active): void
    {
        if (!$active && strtolower($actorId) === strtolower($userId)) {
            Api::fail(ErrorType::BusinessRule, 'user.self_deactivation', 'Business rule violation', 'You cannot deactivate your own account.');
        }
    }

    private function requireOtherAdmin(string $userId): void
    {
        if (!User::where('Id', '!=', $userId)->active()->whereHas('roles', fn ($query) => $query->where('Name', 'Admin'))->exists()) {
            Api::fail(ErrorType::BusinessRule, 'user.last_admin', 'Business rule violation', 'At least one active administrator must remain in the system.');
        }
    }

    private function validatePassword(string $password, string $code): void
    {
        $errors = $this->passwords->errors($password);
        if ($errors) {
            Api::fail(ErrorType::Validation, $code, 'Invalid request', implode(' ', $errors));
        }
    }

    private function revoke(string $userId): int
    {
        return RefreshToken::where('UserId', $userId)->notRevoked()->update(['RevokedAt' => now()]);
    }
}
