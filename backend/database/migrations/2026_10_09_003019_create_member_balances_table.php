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
        Schema::create('MemberBalances', function (Blueprint $table): void {
            $table->uuid('MemberId');
            $table->uuid('ApartmentId');
            $table->decimal('AccrualTotal', 18, 2);
            $table->decimal('PaymentTotal', 18, 2);
            $table->decimal('Balance', 18, 2);
            $table->date('EarliestDueDate')->nullable();
            $table->timestampTz('UpdatedAt')->precision(null);

            $table->primary(['MemberId']);
            $table->foreign('MemberId', 'FK_MemberBalances_Members_MemberId')
                ->references('Id')->on('Members')->cascadeOnDelete();
            $table->index(['ApartmentId', 'Balance'], 'IX_MemberBalances_ApartmentId_Balance');
        });

        DB::statement('ALTER TABLE "MemberBalances" RENAME CONSTRAINT "MemberBalances_pkey" TO "PK_MemberBalances"');
    }

    public function down(): void
    {
        // The later translation migration restores historical names on rollback.
        $translation = require __DIR__.'/2026_11_29_000001_translate_domain_schema_to_english.php';
        $table = Schema::hasTable('MemberBalances') ? 'MemberBalances' : array_flip($translation::TABLES)['MemberBalances'];
        Schema::drop($table);
    }
};
