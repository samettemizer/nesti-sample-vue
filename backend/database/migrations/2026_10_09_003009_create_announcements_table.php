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
        Schema::create('Announcements', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->uuid('ApartmentId');
            $table->string('Title', 200);
            $table->string('Content', 4000);
            $table->date('PublishedOn');
            $table->date('ExpiresOn')->nullable();
            $table->boolean('IsActive');
            $table->uuid('CreatedByUserId');
            $table->timestampTz('CreatedAt')->precision(null);

            $table->primary(['Id']);
            $table->foreign('ApartmentId', 'FK_Announcements_Apartments_ApartmentId')
                ->references('Id')->on('Apartments')->cascadeOnDelete();
            $table->index(['ApartmentId', 'IsActive', 'PublishedOn'], 'IX_Announcements_ApartmentId_IsActive_PublishedOn');
        });

        DB::statement('ALTER TABLE "Announcements" RENAME CONSTRAINT "Announcements_pkey" TO "PK_Announcements"');
    }

    public function down(): void
    {
        // The later translation migration restores historical names on rollback.
        $translation = require __DIR__.'/2026_11_29_000001_translate_domain_schema_to_english.php';
        $table = Schema::hasTable('Announcements') ? 'Announcements' : array_flip($translation::TABLES)['Announcements'];
        Schema::drop($table);
    }
};
