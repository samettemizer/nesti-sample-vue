<?php

namespace App\Domains\Apartments\Listeners;

use App\Domains\Authentication\Events\UserAuthenticated;
use Illuminate\Support\Facades\DB;

final class GrantSingleApartmentAccess
{
    /** Grants apartment access to the administrator of a single-apartment system when UserAuthenticated occurs. */
    public function handle(UserAuthenticated $event): void
    {
        if (! in_array('Admin', $event->roles, true)) {
            return;
        }

        $apartments = DB::table('Apartments')->orderBy('Id')->limit(2)->pluck('Id');
        if ($apartments->count() === 1) {
            DB::table('ApartmentUsers')->insertOrIgnore([
                'UserId' => $event->userId, 'ApartmentId' => $apartments[0], 'AddedAt' => now(),
            ]);
        }
    }
}
