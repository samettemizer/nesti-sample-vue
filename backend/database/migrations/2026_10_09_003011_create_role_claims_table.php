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
        Schema::create('RoleClaims', function (Blueprint $table): void {
            $table->integer('Id')->generatedAs();
            $table->uuid('RoleId');
            $table->text('ClaimType')->nullable();
            $table->text('ClaimValue')->nullable();

            $table->primary(['Id']);
            $table->foreign('RoleId', 'FK_RoleClaims_Roles_RoleId')
                ->references('Id')->on('Roles')->cascadeOnDelete();
            $table->index(['RoleId'], 'IX_RoleClaims_RoleId');
        });

        DB::statement('ALTER TABLE "RoleClaims" RENAME CONSTRAINT "RoleClaims_pkey" TO "PK_RoleClaims"');
    }

    public function down(): void
    {
        Schema::drop('RoleClaims');
    }
};
