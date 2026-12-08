<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-071 butir 6: penanda pengecekan admin pada presensi pegawai.
 * Baris lama dianggap sudah dicek (`verified_at = updated_at`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_attendances', function (Blueprint $table): void {
            $table->timestamp('verified_at')->nullable()->after('note');
            $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('users')->nullOnDelete();
            $table->index('verified_at', 'staff_attendances_verified_at_idx');
        });

        DB::table('staff_attendances')
            ->whereNull('verified_at')
            ->update([
                'verified_at' => DB::raw('updated_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('staff_attendances', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropIndex('staff_attendances_verified_at_idx');
            $table->dropColumn('verified_at');
        });
    }
};
