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
        Schema::create('UserClaims', function (Blueprint $table): void {
            $table->integer('Id')->generatedAs();
            $table->uuid('UserId');
            $table->text('ClaimType')->nullable();
            $table->text('ClaimValue')->nullable();

            $table->primary(['Id']);
            $table->foreign('UserId', 'FK_UserClaims_Users_UserId')
                ->references('Id')->on('Users')->cascadeOnDelete();
            $table->index(['UserId'], 'IX_UserClaims_UserId');
        });

        DB::statement('ALTER TABLE "UserClaims" RENAME CONSTRAINT "UserClaims_pkey" TO "PK_UserClaims"');
    }

    public function down(): void
    {
        Schema::drop('UserClaims');
    }
};
