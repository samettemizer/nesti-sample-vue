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
        Schema::create('RefreshTokens', function (Blueprint $table): void {
            $table->uuid('Id');
            $table->uuid('UserId');
            $table->string('TokenHash', 64);
            $table->timestampTz('ExpiresAt')->precision(null);
            $table->timestampTz('CreatedAt')->precision(null);
            $table->timestampTz('UsedAt')->precision(null)->nullable();
            $table->timestampTz('RevokedAt')->precision(null)->nullable();
            $table->uuid('ReplacedByTokenId')->nullable();
            $table->string('ClientIp', 64)->nullable();

            $table->primary(['Id']);
            $table->foreign('UserId', 'FK_RefreshTokens_Users_UserId')
                ->references('Id')->on('Users')->cascadeOnDelete();
            $table->index(['UserId'], 'IX_RefreshTokens_UserId');
        });

        DB::statement('ALTER TABLE "RefreshTokens" RENAME CONSTRAINT "RefreshTokens_pkey" TO "PK_RefreshTokens"');
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX "IX_RefreshTokens_TokenHash" ON "RefreshTokens" ("TokenHash")
            SQL);
    }

    public function down(): void
    {
        Schema::drop('RefreshTokens');
    }
};
