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
        Schema::create('Transactions', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->uuid('ApartmentId');
            $table->uuid('MemberId');
            $table->string('ExpenseType', 32);
            $table->string('Direction', 16);
            $table->decimal('Amount', 18, 2);
            $table->integer('PeriodYear')->nullable();
            $table->integer('PeriodMonth')->nullable();
            $table->date('DueDate')->nullable();
            $table->string('Description', 500)->nullable();
            $table->date('TransactionDate');
            $table->timestampTz('RecordedAt')->precision(null);
            $table->uuid('CreatedByUserId')->nullable();

            $table->primary(['Id']);
            $table->foreign('ApartmentId', 'FK_Transactions_Apartments_ApartmentId')
                ->references('Id')->on('Apartments')->cascadeOnDelete();
            $table->foreign('MemberId', 'FK_Transactions_Members_MemberId')
                ->references('Id')->on('Members')->cascadeOnDelete();
            $table->index(['ApartmentId', 'TransactionDate'], 'IX_Transactions_ApartmentId_TransactionDate');
            $table->index(['MemberId', 'ExpenseType'], 'IX_Transactions_MemberId_ExpenseType');
            $table->index(['DueDate'], 'IX_Transactions_DueDate');
        });

        DB::statement('ALTER TABLE "Transactions" RENAME CONSTRAINT "Transactions_pkey" TO "PK_Transactions"');
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX "IX_Transactions_Accrual_Unique" ON "Transactions" ("MemberId", "ExpenseType", "PeriodYear", "PeriodMonth") WHERE "Direction" = 'Accrual'
            SQL);
    }

    public function down(): void
    {
        // The later translation migration restores historical names on rollback.
        $translation = require __DIR__.'/2026_11_29_000001_translate_domain_schema_to_english.php';
        $table = Schema::hasTable('Transactions') ? 'Transactions' : array_flip($translation::TABLES)['Transactions'];
        Schema::drop($table);
    }
};
