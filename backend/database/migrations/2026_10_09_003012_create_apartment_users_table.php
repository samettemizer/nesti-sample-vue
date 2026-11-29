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
        Schema::create('ApartmentUsers', function (Blueprint $table): void {
            $table->uuid('ApartmentId');
            $table->uuid('UserId');
            $table->timestampTz('AddedAt')->precision(null);

            $table->primary(['ApartmentId', 'UserId']);
            $table->foreign('ApartmentId', 'FK_ApartmentUsers_Apartments_ApartmentId')
                ->references('Id')->on('Apartments')->cascadeOnDelete();
            $table->foreign('UserId', 'FK_ApartmentUsers_Users_UserId')
                ->references('Id')->on('Users')->cascadeOnDelete();
            $table->index(['UserId'], 'IX_ApartmentUsers_UserId');
        });

        DB::statement('ALTER TABLE "ApartmentUsers" RENAME CONSTRAINT "ApartmentUsers_pkey" TO "PK_ApartmentUsers"');
    }

    public function down(): void
    {
        // The later translation migration restores historical names on rollback.
        $translation = require __DIR__.'/2026_11_29_000001_translate_domain_schema_to_english.php';
        $table = Schema::hasTable('ApartmentUsers') ? 'ApartmentUsers' : array_flip($translation::TABLES)['ApartmentUsers'];
        Schema::drop($table);
    }
};
