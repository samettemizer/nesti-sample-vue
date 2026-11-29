<?php

namespace App\Domains\Members\Observers;

use App\Domains\Members\Models\Member;
use LogicException;

final class MemberObserver
{
    public function creating(Member $member): void
    {
        if ($member->getConnection()->transactionLevel() === 0) {
            throw new LogicException('Member creation requires an active transaction.');
        }
    }

    public function created(Member $member): void
    {
        $member->getConnection()->table('MemberBalances')->insert([
            'MemberId' => $member->Id, 'ApartmentId' => $member->ApartmentId,
            'AccrualTotal' => '0.00', 'PaymentTotal' => '0.00', 'Balance' => '0.00',
            'EarliestDueDate' => null, 'UpdatedAt' => $member->CreatedAt,
        ]);
    }
}
