<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengumpulan tugas yang lewat tenggat memotong poin perilaku siswa satu kali per tugas.
 * Aturan poin "TGS-TELAT" bisa diubah atau dinonaktifkan admin di menu Aturan Poin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignment_submissions', function (Blueprint $table): void {
            $table->foreignId('late_behavior_record_id')->nullable()->after('submitted_by')
                ->constrained('behavior_records')->nullOnDelete();
        });

        if (! DB::table('point_rules')->whereNull('unit_id')->where('code', 'TGS-TELAT')->exists()) {
            DB::table('point_rules')->insert([
                'unit_id' => null,
                'code' => 'TGS-TELAT',
                'name' => 'Terlambat mengumpulkan tugas',
                'category' => 'violation',
                'level' => 'Ringan',
                'points' => 5,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('assignment_submissions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('late_behavior_record_id');
        });
    }
};
