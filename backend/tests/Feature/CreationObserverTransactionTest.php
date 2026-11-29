<?php

namespace Tests\Feature;

use App\Domains\Apartments\Models\Apartment;
use App\Domains\Authentication\Models\User;
use App\Domains\Members\Models\Member;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreationObserverTransactionTest extends TestCase
{
    #[DataProvider('creationModels')]
    public function test_related_record_creation_requires_a_transaction_before_inserting(string $modelClass, ?string $contextProperty, ?array $context): void
    {
        $id = (string) Str::uuid();
        $model = new $modelClass(['Id' => $id]);
        if ($contextProperty !== null) {
            $model->$contextProperty = $context;
        }
        $this->assertSame(0, $model->getConnection()->transactionLevel());

        try {
            $model->save();
            $this->fail('Creation without an enclosing transaction must be rejected.');
        } catch (LogicException $exception) {
            $this->assertFalse($model->exists);
            $this->assertFalse($model->newQuery()->whereKey($id)->exists());
        }
    }

    public static function creationModels(): array
    {
        return [
            'panel assignments' => [User::class, 'initialPanelAssignments', ['roles' => ['Auditor'], 'apartmentIds' => []]],
            'apartment initialization' => [Apartment::class, 'initialExpenseAmounts', []],
            'member balance' => [Member::class, null, null],
        ];
    }
}
