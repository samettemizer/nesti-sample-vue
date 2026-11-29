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
        Schema::create('ApartmentExpenseSettings', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->uuid('ApartmentId');
            $table->string('ExpenseType', 32);
            $table->decimal('DefaultAmount', 18, 2);
            $table->boolean('ChargeTenant');
            $table->boolean('IsActive');
            $table->timestampTz('UpdatedAt')->precision(null);

            $table->primary(['Id']);
            $table->foreign('ApartmentId', 'FK_ApartmentExpenseSettings_Apartments_ApartmentId')
                ->references('Id')->on('Apartments')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE "ApartmentExpenseSettings" RENAME CONSTRAINT "ApartmentExpenseSettings_pkey" TO "PK_ApartmentExpenseSettings"');
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX "IX_ApartmentExpenseSettings_ApartmentId_ExpenseType" ON "ApartmentExpenseSettings" ("ApartmentId", "ExpenseType")
            SQL);
    }

    public function down(): void
    {
        // The later translation migration restores historical names on rollback.
        $translation = require __DIR__.'/2026_11_29_000001_translate_domain_schema_to_english.php';
        $table = Schema::hasTable('ApartmentExpenseSettings') ? 'ApartmentExpenseSettings' : array_flip($translation::TABLES)['ApartmentExpenseSettings'];
        Schema::drop($table);
    }
};
