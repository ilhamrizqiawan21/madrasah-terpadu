<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Guru pengampu ujian: ujian buatan guru otomatis miliknya; ujian buatan admin boleh ditetapkan
 * ke seorang guru atau dibiarkan kosong (dijalankan admin). Ujian lama buatan guru diisi dari pembuatnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->foreignId('teacher_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        $teacherIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'guru')
            ->pluck('model_has_roles.model_id');

        DB::table('exams')->whereIn('created_by', $teacherIds)->update(['teacher_id' => DB::raw('created_by')]);
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('teacher_id');
        });
    }
};
