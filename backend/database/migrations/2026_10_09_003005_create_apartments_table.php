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
        Schema::create('Apartments', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->string('Name', 160);
            $table->string('Address', 400)->nullable();
            $table->string('HeatingType', 32);
            $table->string('WhatsAppNumber', 10)->nullable();
            $table->integer('PaymentDueDay');
            $table->boolean('IsActive');
            $table->timestampTz('CreatedAt')->precision(null);
            $table->uuid('CreatedByUserId');

            $table->primary(['Id']);
            $table->index(['CreatedByUserId'], 'IX_Apartments_CreatedByUserId');
            $table->index(['WhatsAppNumber'], 'IX_Apartments_WhatsAppNumber');
        });

        DB::statement('ALTER TABLE "Apartments" RENAME CONSTRAINT "Apartments_pkey" TO "PK_Apartments"');
    }

    public function down(): void
    {
        // The later translation migration restores historical names on rollback.
        $translation = require __DIR__.'/2026_11_29_000001_translate_domain_schema_to_english.php';
        $table = Schema::hasTable('Apartments') ? 'Apartments' : array_flip($translation::TABLES)['Apartments'];
        Schema::drop($table);
    }
};
