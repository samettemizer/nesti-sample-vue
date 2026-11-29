<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public const TABLES = [
        'Apartmanlar' => 'Apartments',
        'ApartmanGiderAyarlari' => 'ApartmentExpenseSettings',
        'Duyurular' => 'Announcements',
        'ApartmanUsers' => 'ApartmentUsers',
        'MemberBakiyeKalemleri' => 'MemberBalanceItems',
        'MemberBakiyeleri' => 'MemberBalances',
        'ParaHareketleri' => 'Transactions',
    ];

    private const COLUMNS = [
        'Apartmanlar' => [
            'IsinmaTipi' => 'HeatingType',
            'SonOdemeGunu' => 'PaymentDueDay',
        ],
        'ApartmanGiderAyarlari' => [
            'ApartmanId' => 'ApartmentId',
            'GiderTipi' => 'ExpenseType',
            'VarsayilanTutar' => 'DefaultAmount',
            'KiracidanAlinirMi' => 'ChargeTenant',
        ],
        'Duyurular' => [
            'ApartmanId' => 'ApartmentId',
        ],
        'Members' => [
            'ApartmanId' => 'ApartmentId',
            'DaireNo' => 'UnitNumber',
            'SakinTipi' => 'ResidentType',
            'EvSahibiFullName' => 'OwnerFullName',
            'EvSahibiPhoneNumber' => 'OwnerPhoneNumber',
        ],
        'ApartmanUsers' => [
            'ApartmanId' => 'ApartmentId',
        ],
        'MemberBakiyeKalemleri' => [
            'GiderTipi' => 'ExpenseType',
            'ApartmanId' => 'ApartmentId',
            'TahakkukToplam' => 'AccrualTotal',
            'OdemeToplam' => 'PaymentTotal',
            'Bakiye' => 'Balance',
        ],
        'MemberBakiyeleri' => [
            'ApartmanId' => 'ApartmentId',
            'TahakkukToplam' => 'AccrualTotal',
            'OdemeToplam' => 'PaymentTotal',
            'Bakiye' => 'Balance',
            'EnYakinMuhlet' => 'EarliestDueDate',
        ],
        'ParaHareketleri' => [
            'ApartmanId' => 'ApartmentId',
            'GiderTipi' => 'ExpenseType',
            'Yon' => 'Direction',
            'Tutar' => 'Amount',
            'DonemYil' => 'PeriodYear',
            'DonemAy' => 'PeriodMonth',
            'Muhlet' => 'DueDate',
            'IslemTarihi' => 'TransactionDate',
        ],
    ];

    private const CONSTRAINTS = [
        'Apartmanlar' => [
            'PK_Apartmanlar' => 'PK_Apartments',
        ],
        'ApartmanGiderAyarlari' => [
            'PK_ApartmanGiderAyarlari' => 'PK_ApartmentExpenseSettings',
            'FK_ApartmanGiderAyarlari_Apartmanlar_ApartmanId' => 'FK_ApartmentExpenseSettings_Apartments_ApartmentId',
        ],
        'Duyurular' => [
            'PK_Duyurular' => 'PK_Announcements',
            'FK_Duyurular_Apartmanlar_ApartmanId' => 'FK_Announcements_Apartments_ApartmentId',
        ],
        'Members' => [
            'FK_Members_Apartmanlar_ApartmanId' => 'FK_Members_Apartments_ApartmentId',
        ],
        'ApartmanUsers' => [
            'PK_ApartmanUsers' => 'PK_ApartmentUsers',
            'FK_ApartmanUsers_Apartmanlar_ApartmanId' => 'FK_ApartmentUsers_Apartments_ApartmentId',
            'FK_ApartmanUsers_Users_UserId' => 'FK_ApartmentUsers_Users_UserId',
        ],
        'MemberBakiyeKalemleri' => [
            'PK_MemberBakiyeKalemleri' => 'PK_MemberBalanceItems',
            'FK_MemberBakiyeKalemleri_Members_MemberId' => 'FK_MemberBalanceItems_Members_MemberId',
        ],
        'MemberBakiyeleri' => [
            'PK_MemberBakiyeleri' => 'PK_MemberBalances',
            'FK_MemberBakiyeleri_Members_MemberId' => 'FK_MemberBalances_Members_MemberId',
        ],
        'ParaHareketleri' => [
            'PK_ParaHareketleri' => 'PK_Transactions',
            'FK_ParaHareketleri_Apartmanlar_ApartmanId' => 'FK_Transactions_Apartments_ApartmentId',
            'FK_ParaHareketleri_Members_MemberId' => 'FK_Transactions_Members_MemberId',
        ],
    ];

    private const INDEXES = [
        'IX_ApartmanGiderAyarlari_ApartmanId_GiderTipi' => 'IX_ApartmentExpenseSettings_ApartmentId_ExpenseType',
        'IX_Apartmanlar_CreatedByUserId' => 'IX_Apartments_CreatedByUserId',
        'IX_Apartmanlar_WhatsAppNumber' => 'IX_Apartments_WhatsAppNumber',
        'IX_ApartmanUsers_UserId' => 'IX_ApartmentUsers_UserId',
        'IX_Duyurular_ApartmanId_IsActive_PublishedOn' => 'IX_Announcements_ApartmentId_IsActive_PublishedOn',
        'IX_MemberBakiyeKalemleri_ApartmanId' => 'IX_MemberBalanceItems_ApartmentId',
        'IX_MemberBakiyeleri_ApartmanId_Bakiye' => 'IX_MemberBalances_ApartmentId_Balance',
        'IX_Members_ApartmanId_DaireNo' => 'IX_Members_ApartmentId_UnitNumber',
        'IX_Members_ApartmanId_PhoneNumber' => 'IX_Members_ApartmentId_PhoneNumber',
        'IX_ParaHareketleri_ApartmanId_IslemTarihi' => 'IX_Transactions_ApartmentId_TransactionDate',
        'IX_ParaHareketleri_MemberId_GiderTipi' => 'IX_Transactions_MemberId_ExpenseType',
        'IX_ParaHareketleri_Muhlet' => 'IX_Transactions_DueDate',
        'IX_ParaHareketleri_Tahakkuk_Unique' => 'IX_Transactions_Accrual_Unique',
    ];

    private const ENUMS = [
        'Apartments' => ['HeatingType' => ['MerkeziSistem' => 'CentralHeating', 'BireyselKombi' => 'IndividualBoiler']],
        'Members' => ['ResidentType' => ['EvSahibi' => 'Owner', 'Kiraci' => 'Tenant']],
        'ApartmentExpenseSettings' => ['ExpenseType' => ['Aidat' => 'Dues', 'Yakit' => 'Fuel', 'BinaTadilati' => 'BuildingRepairs', 'SairGider' => 'OtherExpenses']],
        'MemberBalanceItems' => ['ExpenseType' => ['Aidat' => 'Dues', 'Yakit' => 'Fuel', 'BinaTadilati' => 'BuildingRepairs', 'SairGider' => 'OtherExpenses']],
        'Transactions' => [
            'ExpenseType' => ['Aidat' => 'Dues', 'Yakit' => 'Fuel', 'BinaTadilati' => 'BuildingRepairs', 'SairGider' => 'OtherExpenses'],
            'Direction' => ['Tahakkuk' => 'Accrual', 'Odeme' => 'Payment'],
        ],
    ];

    public function shouldRun(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    public function up(): void
    {
        $this->translateSchema(true);
    }

    public function down(): void
    {
        $this->translateSchema(false);
    }

    private function translateSchema(bool $forward): void
    {
        DB::transaction(function () use ($forward): void {
            $source = $forward ? 'Apartmanlar' : 'Apartments';
            if (DB::selectOne('SELECT to_regclass(quote_ident(current_schema()) || ?) AS name', ['.'.$this->quote($source)])->name === null) {
                return;
            }

            $tables = $forward ? self::TABLES : array_flip(self::TABLES);
            $lockedTables = array_unique([...array_keys($tables), 'Members']);
            DB::statement('LOCK TABLE '.implode(', ', array_map($this->quote(...), $lockedTables)).' IN ACCESS EXCLUSIVE MODE');

            // Rebuild the predicate in the same transaction as enum values, with writers locked out.
            $index = $forward ? 'IX_ParaHareketleri_Tahakkuk_Unique' : 'IX_Transactions_Accrual_Unique';
            DB::statement('DROP INDEX '.$this->quote($index));

            if (! $forward) {
                $this->translateEnums(false);
            }

            foreach ($tables as $old => $new) {
                DB::statement('ALTER TABLE '.$this->quote($old).' RENAME TO '.$this->quote($new));
            }
            foreach (self::COLUMNS as $legacyTable => $columns) {
                $table = $forward ? (self::TABLES[$legacyTable] ?? $legacyTable) : $legacyTable;
                foreach ($forward ? $columns : array_flip($columns) as $old => $new) {
                    DB::statement('ALTER TABLE '.$this->quote($table).' RENAME COLUMN '.$this->quote($old).' TO '.$this->quote($new));
                }
            }
            foreach (self::CONSTRAINTS as $legacyTable => $constraints) {
                $table = $forward ? (self::TABLES[$legacyTable] ?? $legacyTable) : $legacyTable;
                foreach ($forward ? $constraints : array_flip($constraints) as $old => $new) {
                    DB::statement('ALTER TABLE '.$this->quote($table).' RENAME CONSTRAINT '.$this->quote($old).' TO '.$this->quote($new));
                }
            }
            foreach ($forward ? self::INDEXES : array_flip(self::INDEXES) as $old => $new) {
                if ($old !== $index) {
                    DB::statement('ALTER INDEX '.$this->quote($old).' RENAME TO '.$this->quote($new));
                }
            }

            if ($forward) {
                $this->translateEnums(true);
                DB::statement(<<<'SQL'
                    CREATE UNIQUE INDEX "IX_Transactions_Accrual_Unique" ON "Transactions"
                    ("MemberId", "ExpenseType", "PeriodYear", "PeriodMonth") WHERE "Direction" = 'Accrual'
                    SQL);
            } else {
                DB::statement(<<<'SQL'
                    CREATE UNIQUE INDEX "IX_ParaHareketleri_Tahakkuk_Unique" ON "ParaHareketleri"
                    ("MemberId", "GiderTipi", "DonemYil", "DonemAy") WHERE "Yon" = 'Tahakkuk'
                    SQL);
            }
        });
    }

    private function translateEnums(bool $forward): void
    {
        foreach (self::ENUMS as $table => $columns) {
            foreach ($columns as $column => $values) {
                foreach ($forward ? $values : array_flip($values) as $old => $new) {
                    DB::table($table)->where($column, $old)->update([$column => $new]);
                }
            }
        }
    }

    private function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
};
