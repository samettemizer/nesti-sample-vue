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
        Schema::create('UserLogins', function (Blueprint $table): void {
            $table->text('LoginProvider');
            $table->text('ProviderKey');
            $table->text('ProviderDisplayName')->nullable();
            $table->uuid('UserId');

            $table->primary(['LoginProvider', 'ProviderKey']);
            $table->foreign('UserId', 'FK_UserLogins_Users_UserId')
                ->references('Id')->on('Users')->cascadeOnDelete();
            $table->index(['UserId'], 'IX_UserLogins_UserId');
        });

        DB::statement('ALTER TABLE "UserLogins" RENAME CONSTRAINT "UserLogins_pkey" TO "PK_UserLogins"');
    }

    public function down(): void
    {
        Schema::drop('UserLogins');
    }
};
