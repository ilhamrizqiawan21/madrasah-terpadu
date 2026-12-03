<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_entries', function (Blueprint $table): void {
            $table->foreignId('cash_box_id')->nullable()->after('cash_box')->constrained('cash_boxes')->restrictOnDelete();
            $table->index(['unit_id', 'cash_box_id']);
        });

        $now = now();
        $units = DB::table('units')->orderBy('id')->get(['id']);

        foreach ($units as $unit) {
            $unitId = (int) $unit->id;

            $kasAccountId = DB::table('ledger_accounts')
                ->where('unit_id', $unitId)
                ->where('system_key', 'kas')
                ->value('id');
            $bankAccountId = DB::table('ledger_accounts')
                ->where('unit_id', $unitId)
                ->where('system_key', 'bank')
                ->value('id');

            $cashBoxId = DB::table('cash_boxes')
                ->where('unit_id', $unitId)
                ->where('name', 'Kas Tunai Bendahara')
                ->value('id');

            if ($cashBoxId === null) {
                $cashBoxId = DB::table('cash_boxes')->insertGetId([
                    'unit_id' => $unitId,
                    'kind' => 'cash',
                    'name' => 'Kas Tunai Bendahara',
                    'bank_name' => null,
                    'account_number' => null,
                    'ledger_account_id' => $kasAccountId !== null ? (int) $kasAccountId : null,
                    'is_active' => true,
                    'is_default' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $bankBoxId = DB::table('cash_boxes')
                ->where('unit_id', $unitId)
                ->where('name', 'Bank Resmi Unit')
                ->value('id');

            if ($bankBoxId === null) {
                $bankBoxId = DB::table('cash_boxes')->insertGetId([
                    'unit_id' => $unitId,
                    'kind' => 'bank',
                    'name' => 'Bank Resmi Unit',
                    'bank_name' => null,
                    'account_number' => null,
                    'ledger_account_id' => $bankAccountId !== null ? (int) $bankAccountId : null,
                    'is_active' => true,
                    'is_default' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Satu-satunya pengecualian append-only (ADR-050 / TODO T-2002): hanya mengisi cash_box_id baru.
            DB::table('cash_entries')
                ->where('unit_id', $unitId)
                ->where('cash_box', 'cash')
                ->whereNull('cash_box_id')
                ->update(['cash_box_id' => (int) $cashBoxId]);

            DB::table('cash_entries')
                ->where('unit_id', $unitId)
                ->where('cash_box', '!=', 'cash')
                ->whereNull('cash_box_id')
                ->update(['cash_box_id' => (int) $bankBoxId]);
        }
    }

    public function down(): void
    {
        Schema::table('cash_entries', function (Blueprint $table): void {
            $table->dropIndex(['unit_id', 'cash_box_id']);
            $table->dropConstrainedForeignId('cash_box_id');
        });
    }
};
