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
        Schema::create('UserTokens', function (Blueprint $table): void {
            $table->uuid('UserId');
            $table->text('LoginProvider');
            $table->text('Name');
            $table->text('Value')->nullable();

            $table->primary(['UserId', 'LoginProvider', 'Name']);
            $table->foreign('UserId', 'FK_UserTokens_Users_UserId')
                ->references('Id')->on('Users')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE "UserTokens" RENAME CONSTRAINT "UserTokens_pkey" TO "PK_UserTokens"');
    }

    public function down(): void
    {
        Schema::drop('UserTokens');
    }
};
