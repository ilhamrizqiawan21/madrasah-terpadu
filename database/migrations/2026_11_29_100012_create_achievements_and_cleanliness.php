<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ADR-036: prestasi berpoin, kebersihan kelas, dan aturan poin pendukungnya. */
return new class extends Migration
{
    public const LEVELS = ['SKL' => ['Sekolah', [10, 8, 6, 3]], 'KEC' => ['Kecamatan', [20, 15, 12, 5]], 'KAB' => ['Kabupaten/Kota', [30, 25, 20, 8]], 'PROV' => ['Provinsi', [50, 40, 30, 10]], 'NAS' => ['Nasional', [75, 60, 50, 15]]];

    public const RANKS = ['1' => 'Juara 1', '2' => 'Juara 2', '3' => 'Juara 3', 'P' => 'Peserta/Harapan'];

    public function up(): void
    {
        Schema::create('student_achievements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->string('level', 10);
            $table->string('rank', 5);
            $table->string('organizer', 150)->nullable();
            $table->date('achieved_on');
            $table->string('certificate_path')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('behavior_record_id')->nullable()->constrained('behavior_records')->nullOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['academic_year_id', 'achieved_on']);
        });

        Schema::create('class_cleanliness_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->date('scored_on');
            $table->unsignedTinyInteger('floor');
            $table->unsignedTinyInteger('trash');
            $table->unsignedTinyInteger('shelf');
            $table->unsignedTinyInteger('arrangement');
            $table->unsignedTinyInteger('total');
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['classroom_id', 'scored_on']);
        });

        Schema::create('class_cleanliness_awards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->string('kind', 5);
            $table->foreignId('point_rule_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('students_count');
            $table->foreignId('awarded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['classroom_id', 'period', 'kind']);
        });

        $rules = [];
        foreach (self::LEVELS as $code => [$levelName, $points]) {
            foreach (array_keys(self::RANKS) as $i => $rank) {
                $rules[] = ["PRS-{$code}-{$rank}", 'Prestasi '.self::RANKS[$rank].' tingkat '.$levelName, 'achievement', $levelName, $points[$i]];
            }
        }
        $rules[] = ['KBR-KELAS-TOP', 'Kelas terbersih bulan ini', 'good_deed', null, 5];
        $rules[] = ['KBR-KELAS-LOW', 'Kelas kurang bersih bulan ini', 'violation', 'Ringan', 2];
        $rules[] = ['PL-ALAT-SHOLAT', 'Tidak membawa alat sholat', 'violation', 'Ringan', 5];
        $rules[] = ['PL-JUZ-AMMA', 'Tidak membawa Juz Amma', 'violation', 'Ringan', 5];

        foreach ($rules as [$code, $name, $category, $level, $points]) {
            if (DB::table('point_rules')->whereNull('unit_id')->where('code', $code)->exists()) {
                continue;
            }
            DB::table('point_rules')->insert([
                'unit_id' => null, 'code' => $code, 'name' => $name, 'category' => $category,
                'level' => $level, 'points' => $points, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_cleanliness_awards');
        Schema::dropIfExists('class_cleanliness_scores');
        Schema::dropIfExists('student_achievements');
    }
};
