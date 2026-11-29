<?php

namespace App\Domains\PanelUsers\Observers;

use App\Domains\Authentication\Models\Role;
use App\Domains\Authentication\Models\User;
use LogicException;

final class PanelUserObserver
{
    public function creating(User $user): void
    {
        if ($user->initialPanelAssignments !== null && $user->getConnection()->transactionLevel() === 0) {
            throw new LogicException('Panel user assignments require a transaction.');
        }
    }

    public function created(User $user): void
    {
        $assignments = $user->initialPanelAssignments;
        $user->initialPanelAssignments = null;
        if ($assignments === null) {
            return;
        }

        $user->roles()->sync(Role::on($user->getConnectionName())->whereIn('Name', $assignments['roles'])->pluck('Id')->all());
        foreach ($assignments['apartmentIds'] as $id) {
            $user->getConnection()->table('ApartmentUsers')->insert([
                'UserId' => $user->Id, 'ApartmentId' => $id, 'AddedAt' => now(),
            ]);
        }
    }
}
