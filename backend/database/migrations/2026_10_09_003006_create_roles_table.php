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
        Schema::create('Roles', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->string('Description', 200);
            $table->string('Name', 256)->nullable();
            $table->string('NormalizedName', 256)->nullable();
            $table->text('ConcurrencyStamp')->nullable();

            $table->primary(['Id']);
        });

        DB::statement('ALTER TABLE "Roles" RENAME CONSTRAINT "Roles_pkey" TO "PK_Roles"');
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX "RoleNameIndex" ON "Roles" ("NormalizedName")
            SQL);
    }

    public function down(): void
    {
        Schema::drop('Roles');
    }
};
