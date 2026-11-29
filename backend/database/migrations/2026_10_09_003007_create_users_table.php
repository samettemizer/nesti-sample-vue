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
        Schema::create('Users', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->string('FullName', 160);
            $table->boolean('IsActive');
            $table->timestampTz('CreatedAt')->precision(null);
            $table->uuid('CreatedByUserId')->nullable();
            $table->string('UserName', 256)->nullable();
            $table->string('NormalizedUserName', 256)->nullable();
            $table->string('Email', 256)->nullable();
            $table->string('NormalizedEmail', 256)->nullable();
            $table->boolean('EmailConfirmed');
            $table->text('PasswordHash')->nullable();
            $table->text('SecurityStamp')->nullable();
            $table->text('ConcurrencyStamp')->nullable();
            $table->text('PhoneNumber')->nullable();
            $table->boolean('PhoneNumberConfirmed');
            $table->boolean('TwoFactorEnabled');
            $table->timestampTz('LockoutEnd')->precision(null)->nullable();
            $table->boolean('LockoutEnabled');
            $table->integer('AccessFailedCount');

            $table->primary(['Id']);
            $table->index(['NormalizedEmail'], 'EmailIndex');
        });

        DB::statement('ALTER TABLE "Users" RENAME CONSTRAINT "Users_pkey" TO "PK_Users"');
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX "UserNameIndex" ON "Users" ("NormalizedUserName")
            SQL);
    }

    public function down(): void
    {
        Schema::drop('Users');
    }
};
