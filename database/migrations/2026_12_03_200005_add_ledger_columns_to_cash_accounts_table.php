<?php

declare(strict_types=1);

use App\Models\CashAccount;
use App\Services\Accounting\LedgerAccountService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_accounts', function (Blueprint $table): void {
            $table->string('ledger_type', 20)->nullable()->after('direction');
            $table->foreignId('ledger_account_id')->nullable()->after('ledger_type')
                ->constrained('ledger_accounts')->nullOnDelete();
            $table->index('ledger_account_id');
        });

        // Ubah nama pos tagihan lama "Tagihan · <jenis>" menjadi "Pendapatan <jenis>" (ADR-050 butir 5).
        $prefix = 'Tagihan · ';
        $feeAccounts = DB::table('cash_accounts')
            ->where('name', 'like', $prefix.'%')
            ->orderBy('id')
            ->get(['id', 'unit_id', 'name']);

        foreach ($feeAccounts as $row) {
            $suffix = mb_substr((string) $row->name, mb_strlen($prefix));
            $newName = mb_substr('Pendapatan '.$suffix, 0, 100);
            $exists = DB::table('cash_accounts')
                ->where('unit_id', $row->unit_id)
                ->where('name', $newName)
                ->where('id', '!=', $row->id)
                ->exists();
            if (! $exists) {
                DB::table('cash_accounts')->where('id', $row->id)->update(['name' => $newName]);
            }
        }

        // Isi ledger_type berdasarkan direction + system_key, lalu buat akun pembukuan 1:1.
        $ledgerAccounts = app(LedgerAccountService::class);
        foreach (CashAccount::query()->orderBy('id')->get() as $account) {
            $type = CashAccount::defaultLedgerType($account->direction, $account->system_key);
            $account->forceFill(['ledger_type' => $type])->save();
            $ledgerAccounts->ensureCashAccountLedger($account);
        }

        Schema::dropIfExists('ledger_mappings');
    }

    public function down(): void
    {
        if (! Schema::hasTable('ledger_mappings')) {
            Schema::create('ledger_mappings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
                $table->foreignId('cash_account_id')->unique()->constrained('cash_accounts')->cascadeOnDelete();
                $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->cascadeOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('cash_accounts', function (Blueprint $table): void {
            $table->dropForeign(['ledger_account_id']);
            $table->dropIndex(['ledger_account_id']);
            $table->dropColumn(['ledger_type', 'ledger_account_id']);
        });
    }
};
