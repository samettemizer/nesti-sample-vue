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
        Schema::create('Members', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->uuid('ApartmentId');
            $table->string('FirstName', 80);
            $table->string('LastName', 80);
            $table->string('UnitNumber', 10);
            $table->string('PhoneNumber', 10);
            $table->string('ResidentType', 16);
            $table->string('OwnerFullName', 160)->nullable();
            $table->string('OwnerPhoneNumber', 10)->nullable();
            $table->string('Email', 256)->nullable();
            $table->string('PasswordHash', 256)->nullable();
            $table->boolean('IsActive');
            $table->string('Notes', 1000)->nullable();
            $table->timestampTz('CreatedAt')->precision(null);
            $table->timestampTz('UpdatedAt')->precision(null)->nullable();

            $table->primary(['Id']);
            $table->foreign('ApartmentId', 'FK_Members_Apartments_ApartmentId')
                ->references('Id')->on('Apartments')->cascadeOnDelete();
            $table->index(['ApartmentId', 'UnitNumber'], 'IX_Members_ApartmentId_UnitNumber');
            $table->index(['PhoneNumber'], 'IX_Members_PhoneNumber');
        });

        DB::statement('ALTER TABLE "Members" RENAME CONSTRAINT "Members_pkey" TO "PK_Members"');
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX "IX_Members_ApartmentId_PhoneNumber" ON "Members" ("ApartmentId", "PhoneNumber")
            SQL);
    }

    public function down(): void
    {
        Schema::drop('Members');
    }
};
