<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function shouldRun(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    public function up(): void
    {
        Schema::create('MemberBalanceItems', function (Blueprint $table): void {
            $table->uuid('MemberId');
            $table->string('ExpenseType', 32);
            $table->uuid('ApartmentId');
            $table->decimal('AccrualTotal', 18, 2);
            $table->decimal('PaymentTotal', 18, 2);
            $table->decimal('Balance', 18, 2);
            $table->timestampTz('UpdatedAt')->precision(null);

            $table->primary(['MemberId', 'ExpenseType']);
            $table->foreign('MemberId', 'FK_MemberBalanceItems_Members_MemberId')
                ->references('Id')->on('Members')->cascadeOnDelete();
            $table->index(['ApartmentId'], 'IX_MemberBalanceItems_ApartmentId');
        });

        DB::statement('ALTER TABLE "MemberBalanceItems" RENAME CONSTRAINT "MemberBalanceItems_pkey" TO "PK_MemberBalanceItems"');
    }

    public function down(): void
    {
        Schema::drop('MemberBalanceItems');
    }
};
