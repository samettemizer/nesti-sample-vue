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
        Schema::create('UserRoles', function (Blueprint $table): void {
            $table->uuid('UserId');
            $table->uuid('RoleId');

            $table->primary(['UserId', 'RoleId']);
            $table->foreign('RoleId', 'FK_UserRoles_Roles_RoleId')
                ->references('Id')->on('Roles')->cascadeOnDelete();
            $table->foreign('UserId', 'FK_UserRoles_Users_UserId')
                ->references('Id')->on('Users')->cascadeOnDelete();
            $table->index(['RoleId'], 'IX_UserRoles_RoleId');
        });

        DB::statement('ALTER TABLE "UserRoles" RENAME CONSTRAINT "UserRoles_pkey" TO "PK_UserRoles"');
    }

    public function down(): void
    {
        Schema::drop('UserRoles');
    }
};
