<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\Semester;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Extracurricular;
use App\Models\User;
use App\Services\Features\FeatureFlags;

/**
 * Katalog menu staf (ADR-028): satu-satunya sumber grup, ikon, dan item sidebar.
 *
 * Item jadi menunjuk rute nyata. Item `soon` belum dibangun: tampil berlabel "Segera"
 * dan membuka `admin.soon` (atau rute bernama lama yang kini merender halaman yang sama).
 * Menu tidak pernah menampilkan rute yang akan ditolak: item disaring izin, dan item
 * ber-`feature` disembunyikan saat modulnya dimatikan (T-211).
 *
 * @phpstan-type CatalogItem array{
 *     label: string,
 *     section?: string,
 *     permission: string,
 *     route?: string,
 *     query?: array<string, string>,
 *     feature?: Feature,
 *     soon?: string,
 *     hide_for?: string,
 *     coach_only?: bool,
 *     not_for?: list<string>,
 *     homeroom_only?: bool,
 *     homeroom_unless?: string,
 *     even_semester_only?: bool,
 *     description?: string,
 *     plan?: string,
 * }
 * @phpstan-type CatalogGroup array{key: string, label: string, icon: string, items: list<CatalogItem>}
 */
final class Navigation
{
    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     icon: string,
     *     items: list<array{label: string, route: string, href: string, permission: string, soon: bool, section: string|null}>
     * }>
     */
    public static function forUser(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $flags = app(FeatureFlags::class);
        $isEvenSemester = AcademicYear::query()->where('is_active', true)->first()?->semester === Semester::Genap;
        $result = [];

        foreach (self::catalog() as $group) {
            $visibleItems = [];
            $section = null;
            $shownSection = null;

            foreach ($group['items'] as $item) {
                // Subjudul berlaku sampai item ber-`section` berikutnya, termasuk bila item pembukanya tersembunyi.
                $section = $item['section'] ?? $section;

                if (! $user->canAny(explode('|', $item['permission']))) {
                    continue;
                }

                if (isset($item['feature']) && ! $flags->enabled($item['feature'])) {
                    continue;
                }

                // Item versi pribadi (mis. Jadwal Mengajar Saya) disembunyikan bagi yang memegang versi kelolanya.
                if (isset($item['hide_for']) && $user->can($item['hide_for'])) {
                    continue;
                }

                // Peran manajerial (kepala unit) tidak melihat alat kerja harian guru/bendahara.
                if (isset($item['not_for']) && $user->hasAnyRole($item['not_for'])) {
                    continue;
                }

                // Menu khusus pembina ekskul: guru tanpa izin kelola kelas hanya melihatnya bila ia membina ekskul.
                if (($item['coach_only'] ?? false)
                    && ! $user->can(Permission::ClassroomsManage->value)
                    && ! Extracurricular::query()->where('coach_user_id', $user->id)->exists()) {
                    continue;
                }

                // Laporan untuk wali kelas: tanpa izin laporan, tampil hanya bila ia wali kelas.
                if (($item['homeroom_only'] ?? false)
                    && ! $user->can(Permission::ReportsView->value)
                    && ! Classroom::query()->where('homeroom_teacher_id', $user->id)->exists()) {
                    continue;
                }

                // Menu wali kelas e-rapor: tampil bila ia wali kelas, atau memegang izin pengecualiannya.
                if (isset($item['homeroom_unless'])
                    && ($item['homeroom_unless'] === '' || ! $user->can($item['homeroom_unless']))
                    && ! Classroom::query()
                        ->where('homeroom_teacher_id', $user->id)
                        ->where('is_active', true)
                        ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                        ->exists()) {
                    continue;
                }

                if (($item['even_semester_only'] ?? false) && ! $isEvenSemester) {
                    continue;
                }

                $route = $item['route'] ?? 'admin.soon';
                if (str_starts_with($route, 'admin.')
                    && ! $user->hasAnyRole(array_map(fn (Role $role): string => $role->value, Role::adminArea()))) {
                    continue;
                }

                $visibleItems[] = [
                    'label' => $item['label'],
                    'route' => $route,
                    'href' => isset($item['route'])
                        ? AppUrl::routePath($item['route'], $item['query'] ?? [])
                        : AppUrl::routePath('admin.soon', ['module' => $item['soon'] ?? '']),
                    'permission' => $item['permission'],
                    'soon' => isset($item['soon']),
                    // Ditampilkan hanya di item pertama yang terlihat dalam subjudulnya.
                    'section' => $section !== $shownSection ? $section : null,
                ];
                $shownSection = $section;
            }

            if ($visibleItems !== []) {
                $result[] = [
                    'key' => $group['key'],
                    'label' => $group['label'],
                    'icon' => $group['icon'],
                    'items' => $visibleItems,
                ];
            }
        }

        return $result;
    }

    /**
     * Item menu yang sudah dibangun, dicari dari nama rutenya (izin dan kunci fitur untuk tautan di luar sidebar).
     *
     * @return array{permission: string, feature: Feature|null}|null
     */
    public static function routeItem(string $route): ?array
    {
        foreach (self::catalog() as $group) {
            foreach ($group['items'] as $item) {
                if (($item['route'] ?? null) === $route) {
                    return ['permission' => $item['permission'], 'feature' => $item['feature'] ?? null];
                }
            }
        }

        return null;
    }

    /**
     * Data halaman "sedang disiapkan" untuk satu item `soon`, atau null bila tidak dikenal.
     *
     * @return array{label: string, group: string, permission: string, feature: ?Feature, description: string, plan: string}|null
     */
    public static function soonItem(string $slug): ?array
    {
        foreach (self::catalog() as $group) {
            foreach ($group['items'] as $item) {
                if (($item['soon'] ?? null) === $slug) {
                    return [
                        'label' => $item['label'],
                        'group' => $group['label'],
                        'permission' => $item['permission'],
                        'feature' => $item['feature'] ?? null,
                        'description' => $item['description'] ?? '',
                        'plan' => $item['plan'] ?? 'Belum dijadwalkan',
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Grup berasal dari sidebar admin aplikasi lama (docs/legacy/admin-sidebar.md), tetapi urutan disusun
     * ulang mengikuti alur kerja (arahan pemilik 2026-11-30): data induk dulu, lalu kegiatan harian, lalu rekap.
     * Grup panjang dibagi subjudul lewat `section` pada item pertama tiap bagian.
     *
     * @return list<CatalogGroup>
     */
    private static function catalog(): array
    {
        $staff = Permission::StudentsView->value;
        $settings = Permission::SettingsManage->value;
        $finance = Permission::InvoicesView->value;
        $reports = Permission::ReportsView->value;

        return [
            [
                'key' => 'pengguna',
                'label' => 'Pengguna',
                'icon' => 'users',
                'items' => [
                    ['section' => 'Data Siswa', 'label' => 'Siswa', 'route' => 'admin.students.index', 'permission' => $staff],
                    ['label' => 'Orang Tua / Wali', 'route' => 'admin.guardians.index', 'permission' => Permission::GuardiansManage->value.'|'.Permission::UsersView->value],
                    ['label' => 'Mutasi Siswa', 'route' => 'admin.students.mutations.index', 'permission' => Permission::StudentsManage->value],
                    ['section' => 'Guru & Staf', 'label' => 'Guru & Staf', 'route' => 'admin.users.index', 'permission' => Permission::UsersManage->value.'|'.Permission::UsersView->value],
                    ['label' => 'Peran & Hak Akses', 'route' => 'admin.roles.index', 'permission' => Permission::UsersManage->value],
                    ['label' => 'Undangan Rapat', 'route' => 'admin.meetings.index', 'permission' => Permission::UsersManage->value],
                    ['section' => 'Alumni', 'label' => 'Data Alumni', 'route' => 'admin.alumni.index', 'permission' => Permission::StudentsManage->value],
                    ['label' => 'Survei Alumni', 'route' => 'admin.alumni.create', 'permission' => Permission::StudentsManage->value],
                ],
            ],
            [
                'key' => 'ppdb',
                'label' => 'Penerimaan Siswa',
                'icon' => 'user-plus',
                'items' => [
                    ['label' => 'Dashboard PPDB', 'route' => 'admin.ppdb.dashboard', 'permission' => Permission::StudentsManage->value.'|'.Permission::PpdbView->value],
                    ['label' => 'Pengaturan PPDB', 'route' => 'admin.ppdb.waves.index', 'permission' => Permission::StudentsManage->value.'|'.Permission::PpdbView->value],
                    ['label' => 'Data Pendaftar', 'route' => 'admin.ppdb.applicants.index', 'permission' => Permission::StudentsManage->value.'|'.Permission::PpdbView->value],
                    ['label' => 'Pembayaran PPDB', 'route' => 'admin.ppdb.cashier.index', 'permission' => Permission::StudentsManage->value.'|'.Permission::PaymentsReceive->value.'|'.Permission::PpdbView->value],
                    ['label' => 'Jadwal Seleksi', 'route' => 'admin.ppdb.schedule.index', 'permission' => Permission::StudentsManage->value.'|'.Permission::PpdbView->value],
                    ['label' => 'Seleksi & Penerimaan', 'route' => 'admin.ppdb.selection.index', 'permission' => Permission::StudentsManage->value.'|'.Permission::PpdbView->value],
                ],
            ],
            [
                'key' => 'akademik',
                'label' => 'Akademik',
                'icon' => 'graduation-cap',
                'items' => [
                    ['section' => 'Data Dasar', 'label' => 'Tahun Ajaran', 'route' => 'admin.academic-years.index', 'permission' => Permission::AcademicYearsManage->value],
                    ['label' => 'Gedung', 'route' => 'admin.buildings.index', 'permission' => Permission::ClassroomsManage->value],
                    ['label' => 'Ruangan & Lab', 'route' => 'admin.rooms.index', 'permission' => Permission::ClassroomsManage->value],
                    ['label' => 'Tingkat Kelas', 'route' => 'admin.academic-masters.index', 'query' => ['kind' => 'tingkat'], 'permission' => Permission::ClassroomsManage->value],
                    ['label' => 'Jurusan', 'route' => 'admin.academic-masters.index', 'query' => ['kind' => 'jurusan'], 'permission' => Permission::ClassroomsManage->value],
                    ['label' => 'Rombel', 'route' => 'admin.academic-masters.index', 'query' => ['kind' => 'rombel'], 'permission' => Permission::ClassroomsManage->value],
                    ['label' => 'Kelas & Wali Kelas', 'route' => 'admin.classrooms.index', 'permission' => Permission::ClassroomsManage->value],
                    ['label' => 'Mata Pelajaran', 'route' => 'admin.cbt.subjects.index', 'permission' => Permission::CbtView->value, 'feature' => Feature::Cbt, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Tujuan Pembelajaran', 'route' => 'admin.learning-objectives.index', 'permission' => Permission::ClassroomsManage->value.'|'.Permission::CbtTeach->value],
                    ['label' => 'Ekstrakurikuler', 'route' => 'admin.extracurriculars.index', 'permission' => Permission::ClassroomsManage->value],
                    ['section' => 'Jadwal', 'label' => 'Jam Pelajaran', 'route' => 'admin.lesson-periods.index', 'permission' => Permission::ClassroomsManage->value, 'feature' => Feature::LessonSchedule],
                    ['label' => 'Ketersediaan Guru', 'route' => 'admin.teacher-availability.index', 'permission' => Permission::ClassroomsManage->value, 'feature' => Feature::LessonSchedule],
                    ['label' => 'Susun Jadwal', 'route' => 'admin.lesson-schedules.matrix', 'permission' => Permission::ClassroomsManage->value, 'feature' => Feature::LessonSchedule],
                    ['label' => 'Jadwal Pelajaran', 'route' => 'admin.lesson-schedules.index', 'permission' => Permission::ClassroomsManage->value, 'feature' => Feature::LessonSchedule],
                    ['label' => 'Beban Mengajar Guru', 'route' => 'admin.teaching-loads.index', 'permission' => Permission::ClassroomsManage->value.'|'.Permission::PayrollManage->value],
                    ['label' => 'Presensi Guru per JP', 'route' => 'admin.teaching-sessions.index', 'permission' => Permission::TeachingSessionsManage->value],
                    ['label' => 'JP Pengganti', 'route' => 'admin.teaching-sessions.mine', 'permission' => Permission::TeachingSessionsClaim->value],
                    ['label' => 'Jadwal Mengajar Saya', 'route' => 'admin.lesson-schedules.mine', 'permission' => Permission::CbtTeach->value, 'feature' => Feature::LessonSchedule, 'hide_for' => Permission::ClassroomsManage->value],
                    ['label' => 'Peminjaman Ruangan', 'route' => 'admin.room-bookings.index', 'permission' => Permission::RoomsBook->value, 'not_for' => [Role::UnitHead->value]],
                    ['section' => 'Kegiatan Belajar', 'label' => 'Supervisi Modul Ajar', 'route' => 'admin.teaching-modules.index', 'permission' => Permission::TeachingModulesUpload->value.'|'.Permission::TeachingModulesReview->value],
                    ['label' => 'Anggota & Nilai Ekskul', 'route' => 'admin.extracurriculars.members', 'permission' => Permission::ClassroomsManage->value.'|'.Permission::CbtTeach->value, 'coach_only' => true],
                    ['section' => 'Akhir Tahun', 'label' => 'Keputusan Kenaikan Kelas', 'route' => 'admin.students.promotion-decisions.index', 'permission' => Permission::CbtTeach->value, 'homeroom_only' => true, 'not_for' => [Role::Admin->value, Role::UnitHead->value]],
                    ['label' => 'Kenaikan Kelas', 'route' => 'admin.students.promotions.index', 'permission' => Permission::StudentsManage->value.'|'.Permission::StudentsReview->value, 'even_semester_only' => true],
                    ['label' => 'Kelulusan & SKL', 'route' => 'admin.graduations.index', 'permission' => Permission::StudentsManage->value.'|'.Permission::StudentsReview->value, 'even_semester_only' => true],
                ],
            ],
            [
                'key' => 'e-learning',
                'label' => 'E-Learning & CBT',
                'icon' => 'monitor-play',
                'items' => [
                    ['section' => 'Tugas', 'label' => 'Tugas & PR', 'route' => 'admin.assignments.index', 'permission' => Permission::StudentsView->value, 'feature' => Feature::Assignments, 'not_for' => [Role::Counselor->value, Role::UnitHead->value]],
                    ['section' => 'Ujian CBT', 'label' => 'Bank Soal', 'route' => 'admin.cbt.question-bank.index', 'permission' => Permission::CbtView->value, 'feature' => Feature::Cbt, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Jadwal Ujian', 'route' => 'admin.cbt.exams.index', 'permission' => Permission::CbtView->value, 'feature' => Feature::Cbt],
                    ['label' => 'PIN Ujian Siswa', 'route' => 'admin.cbt.pins.index', 'permission' => Permission::CbtView->value, 'feature' => Feature::Cbt, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Pantau Ujian', 'route' => 'admin.cbt.monitor-overview.index', 'permission' => Permission::CbtView->value, 'feature' => Feature::Cbt],
                    ['label' => 'Hasil Ujian', 'route' => 'admin.cbt.results-overview.index', 'permission' => Permission::CbtView->value, 'feature' => Feature::Cbt],
                ],
            ],
            [
                'key' => 'rapor',
                'label' => 'E-Rapor',
                'icon' => 'clipboard-check',
                'items' => [
                    // E-Rapor mengikuti alur rapor-sts (ADR-043): guru → wali kelas → operator → kepala.
                    ['section' => 'Penilaian', 'label' => 'Penilaian Rapor', 'route' => 'admin.report-grades.index', 'permission' => Permission::GradesInput->value, 'feature' => Feature::ReportCards, 'not_for' => [Role::Admin->value, Role::UnitHead->value]],
                    ['label' => 'Remedial', 'route' => 'admin.remedial.index', 'permission' => Permission::GradesInput->value, 'feature' => Feature::ReportCards, 'not_for' => [Role::Admin->value, Role::UnitHead->value]],
                    ['section' => 'Wali Kelas', 'label' => 'Kehadiran & Catatan', 'route' => 'admin.report-classes.records', 'permission' => Permission::GradesView->value, 'feature' => Feature::ReportCards, 'homeroom_unless' => ''],
                    ['label' => 'Status Nilai', 'route' => 'admin.report-classes.status', 'permission' => Permission::GradesView->value.'|'.Permission::GradesManage->value, 'feature' => Feature::ReportCards, 'homeroom_unless' => Permission::GradesManage->value, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Remedial Kelas', 'route' => 'admin.remedial.classroom', 'permission' => Permission::GradesView->value.'|'.Permission::GradesManage->value, 'feature' => Feature::ReportCards, 'homeroom_unless' => Permission::GradesManage->value, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Cetak Rapor', 'route' => 'admin.report-classes.print', 'permission' => Permission::GradesView->value.'|'.Permission::GradesManage->value, 'feature' => Feature::ReportCards, 'homeroom_unless' => Permission::GradesManage->value, 'not_for' => [Role::UnitHead->value]],
                    ['section' => 'Pemantauan', 'label' => 'Pemantauan Nilai', 'route' => 'admin.report-monitor.dashboard', 'permission' => Permission::GradesMonitor->value, 'feature' => Feature::ReportCards],
                    ['label' => 'Rekap Nilai (Leger)', 'route' => 'admin.report-monitor.ledger', 'permission' => Permission::GradesMonitor->value, 'feature' => Feature::ReportCards],
                    ['label' => 'Kinerja Input Guru', 'route' => 'admin.report-monitor.teachers', 'permission' => Permission::GradesMonitor->value, 'feature' => Feature::ReportCards],
                    ['label' => 'Rekap Remedial', 'route' => 'admin.remedial.recap', 'permission' => Permission::GradesMonitor->value, 'feature' => Feature::ReportCards],
                    ['label' => 'Lihat Rapor', 'route' => 'admin.report-classes.print', 'permission' => Permission::GradesMonitor->value, 'feature' => Feature::ReportCards, 'hide_for' => Permission::GradesManage->value],
                    ['section' => 'Pengaturan', 'label' => 'Nilai KKTP', 'route' => 'admin.report-settings.kktp', 'permission' => Permission::GradesManage->value, 'feature' => Feature::ReportCards],
                    ['label' => 'Pengaturan Cetak', 'route' => 'admin.report-settings.print', 'permission' => Permission::GradesManage->value, 'feature' => Feature::ReportCards],
                ],
            ],
            [
                'key' => 'absensi',
                'label' => 'Absensi',
                'icon' => 'calendar-check',
                'items' => [
                    ['section' => 'Pengaturan', 'label' => 'Jam Absensi', 'route' => 'admin.attendance-hours.index', 'permission' => Permission::UnitsManage->value],
                    ['label' => 'Kalender Sekolah', 'route' => 'admin.attendance.calendar.index', 'permission' => Permission::AttendanceView->value, 'feature' => Feature::Attendance],
                    ['label' => 'Kartu Siswa', 'route' => 'admin.student-cards.index', 'permission' => Permission::StudentsManage->value],
                    ['section' => 'Siswa', 'label' => 'Scan Kartu', 'route' => 'gate.index', 'permission' => Permission::AttendanceScan->value, 'feature' => Feature::Attendance],
                    ['label' => 'Kehadiran Siswa', 'route' => 'admin.attendance.index', 'permission' => Permission::AttendanceView->value, 'feature' => Feature::Attendance],
                    ['label' => 'Absensi per Mapel', 'route' => 'admin.subject-attendance.index', 'permission' => Permission::AttendanceView->value, 'not_for' => [Role::Counselor->value, Role::UnitHead->value]],
                    ['label' => 'Izin Siswa', 'route' => 'admin.attendance.leaves.index', 'permission' => Permission::AttendanceView->value, 'feature' => Feature::Attendance],
                    ['section' => 'Pegawai', 'label' => 'Absensi Pegawai', 'route' => 'admin.staff-attendance.index', 'permission' => Permission::UsersManage->value, 'feature' => Feature::StaffAttendance],
                    ['label' => 'Kartu Pegawai', 'route' => 'admin.staff-cards.index', 'permission' => Permission::UsersManage->value, 'feature' => Feature::StaffAttendance],
                    ['label' => 'Mesin Sidik Jari', 'route' => 'admin.biometric-logs.index', 'permission' => Permission::FrontDeskManage->value],
                    ['label' => 'Izin & Cuti Pegawai', 'route' => 'admin.staff-leaves.index', 'permission' => Permission::StudentsView->value, 'feature' => Feature::StaffAttendance],
                    ['label' => 'Denda & Potongan', 'route' => 'admin.staff-penalties.index', 'permission' => Permission::UsersManage->value],
                    ['section' => 'Tamu', 'label' => 'Buku Tamu', 'route' => 'admin.guest-book.index', 'permission' => Permission::FrontDeskManage->value],
                ],
            ],
            [
                'key' => 'kesiswaan',
                'label' => 'Kesiswaan & Asrama',
                'icon' => 'heart-handshake',
                'items' => [
                    ['section' => 'Tata Tertib & BK', 'label' => 'Tata Tertib & Poin', 'route' => 'admin.behavior.rules.index', 'permission' => Permission::PointRulesManage->value, 'feature' => Feature::Behavior],
                    ['label' => 'Buku Saku BK', 'route' => 'admin.behavior.index', 'permission' => Permission::BehaviorView->value, 'feature' => Feature::Behavior],
                    ['label' => 'Keterlambatan', 'route' => 'admin.behavior.late.index', 'permission' => Permission::BehaviorRecord->value, 'feature' => Feature::Behavior],
                    ['label' => 'Prestasi Siswa', 'route' => 'admin.behavior.achievements.index', 'permission' => Permission::BehaviorView->value, 'feature' => Feature::Behavior],
                    ['label' => 'Kebersihan Kelas', 'route' => 'admin.behavior.cleanliness.index', 'permission' => Permission::BehaviorRecord->value, 'feature' => Feature::Behavior],
                    ['label' => 'Reward & Voucher', 'route' => 'admin.behavior.rewards.index', 'permission' => Permission::RewardsApprove->value, 'feature' => Feature::Rewards],
                    ['label' => 'Tindak Lanjut BK', 'route' => 'admin.behavior.discipline.index', 'permission' => Permission::ThresholdsManage->value, 'feature' => Feature::Behavior],
                    ['label' => 'Catatan Konseling', 'route' => 'admin.counseling.index', 'permission' => Permission::CounselingManage->value.'|'.Permission::CounselingView->value.'|'.Permission::CbtTeach->value, 'feature' => Feature::Behavior, 'homeroom_only' => true],
                    ['label' => 'Penilaian Karakter', 'route' => 'admin.character.index', 'permission' => Permission::AttitudeView->value, 'feature' => Feature::Attitude],
                    ['section' => 'Asrama', 'label' => 'Kamar Asrama', 'route' => 'admin.dormitory.index', 'permission' => Permission::StudentsManage->value, 'feature' => Feature::Dormitory],
                    ['label' => 'Izin Pulang Asrama', 'route' => 'admin.boarding-passes.index', 'permission' => Permission::StudentsManage->value],
                ],
            ],
            [
                'key' => 'keagamaan',
                'label' => 'Tahfidz & Ibadah',
                'icon' => 'moon-star',
                'items' => [
                    ['section' => 'Pengaturan Hafalan', 'label' => 'Daftar Surat', 'route' => 'admin.quran.surahs.index', 'permission' => Permission::QuranManage->value, 'feature' => Feature::Quran],
                    ['label' => 'Daftar Hadits', 'route' => 'admin.quran.materials.index', 'query' => ['kind' => 'hadith'], 'permission' => Permission::QuranManage->value, 'feature' => Feature::Quran],
                    ['label' => 'Daftar Doa', 'route' => 'admin.quran.materials.index', 'query' => ['kind' => 'prayer'], 'permission' => Permission::QuranManage->value, 'feature' => Feature::Quran],
                    ['label' => 'Target Hafalan', 'route' => 'admin.quran.targets.index', 'permission' => Permission::QuranManage->value, 'feature' => Feature::Quran],
                    ['label' => 'Rubrik Hafalan', 'route' => 'admin.quran.rubrics.index', 'permission' => Permission::QuranManage->value, 'feature' => Feature::Quran],
                    ['section' => 'Setoran & PIB', 'label' => 'Setoran Tahfidz', 'route' => 'admin.quran.index', 'permission' => Permission::QuranView->value, 'feature' => Feature::Quran, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Hafalan Hadits', 'route' => 'admin.quran.index', 'query' => ['kind' => 'hadith'], 'permission' => Permission::QuranView->value, 'feature' => Feature::Quran, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Hafalan Doa', 'route' => 'admin.quran.index', 'query' => ['kind' => 'prayer'], 'permission' => Permission::QuranView->value, 'feature' => Feature::Quran, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Praktik Ibadah (PIB)', 'route' => 'admin.quran.pib.index', 'permission' => Permission::QuranView->value, 'feature' => Feature::Quran, 'not_for' => [Role::UnitHead->value]],
                    ['section' => 'Mutabaah', 'label' => 'Item Mutabaah', 'route' => 'admin.habits.items.index', 'permission' => Permission::HabitsManage->value, 'feature' => Feature::Habits],
                    ['label' => 'Mutabaah Harian', 'route' => 'admin.habits.verify.index', 'permission' => Permission::HabitsVerify->value, 'feature' => Feature::Habits],
                    ['label' => 'Rekap Mutabaah', 'route' => 'admin.habits.recap.index', 'permission' => Permission::HabitsVerify->value, 'feature' => Feature::Habits],
                ],
            ],
            [
                'key' => 'keuangan',
                'label' => 'Keuangan Siswa',
                'icon' => 'wallet',
                'items' => [
                    ['section' => 'Pengaturan Biaya', 'label' => 'Jenis & Tarif Biaya', 'route' => 'admin.fee-types.index', 'permission' => Permission::FeeTypesManage->value, 'feature' => Feature::Billing],
                    ['label' => 'Diskon & Beasiswa', 'route' => 'admin.discounts.index', 'permission' => Permission::FeeTypesManage->value, 'feature' => Feature::Billing],
                    ['label' => 'Saldo Awal', 'route' => 'admin.opening-balances.index', 'permission' => Permission::InvoicesIssue->value, 'feature' => Feature::Billing],
                    ['label' => 'Terbitkan Tagihan', 'route' => 'admin.billing-runs.create', 'permission' => Permission::InvoicesIssue->value, 'feature' => Feature::Billing],
                    ['label' => 'Syarat Ujian', 'route' => 'admin.exam-periods.index', 'permission' => $finance, 'feature' => Feature::ExamEligibility],
                    ['section' => 'Pembayaran', 'label' => 'Kasir Sekolah', 'route' => 'admin.cashier.index', 'permission' => Permission::PaymentsReceive->value, 'feature' => Feature::Billing],
                    ['label' => 'Tagihan', 'route' => 'admin.invoices.index', 'permission' => $finance, 'feature' => Feature::Billing, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Data SPP', 'route' => 'admin.spp-data.index', 'permission' => $finance, 'feature' => Feature::Billing],
                    ['label' => 'Kartu SPP', 'route' => 'admin.spp-cards.index', 'permission' => $finance, 'feature' => Feature::Billing, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Siswa Bersaudara', 'route' => 'admin.siblings.index', 'permission' => Permission::SiblingsView->value, 'feature' => Feature::Billing],
                    ['label' => 'Bukti Transfer', 'route' => 'admin.transfer-proofs.index', 'permission' => Permission::PaymentsReconcile->value, 'feature' => Feature::Billing],
                    ['label' => 'Pembayaran Online', 'route' => 'admin.online-payments.index', 'permission' => Permission::PaymentsReconcile->value, 'feature' => Feature::Midtrans],
                ],
            ],
            [
                'key' => 'akuntansi',
                'label' => 'Akuntansi & Kas',
                'icon' => 'landmark',
                'items' => [
                    ['section' => 'Pengaturan Akun', 'label' => 'Kategori Akun', 'route' => 'admin.cash-accounts.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Rekening Kas', 'route' => 'admin.cash-boxes.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Akun Rekening', 'route' => 'admin.ledger-accounts.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Alokasi Dana', 'route' => 'admin.cash-allocations.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['section' => 'Kas Harian', 'label' => 'Buku Kas Umum', 'route' => 'admin.cash-book.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Data Transaksi', 'route' => 'admin.transactions.index', 'permission' => Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Pemasukan Lain', 'route' => 'admin.external-income.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Penggajian', 'route' => 'admin.payroll.index', 'permission' => Permission::PayrollManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Master Tunjangan', 'route' => 'admin.allowances.index', 'permission' => Permission::PayrollManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Master Tarif JP', 'route' => 'admin.jp-rates.index', 'permission' => Permission::PayrollManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Zakat & Infak (ZIS)', 'route' => 'admin.zis.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['section' => 'Dana BOS', 'label' => 'Dana BOS Masuk', 'route' => 'admin.bos-tranches.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'RKAS BOS', 'route' => 'admin.bos-rkas.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'BKU BOS', 'route' => 'admin.bos-bku.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['section' => 'Pembukuan', 'label' => 'Jurnal Pembukuan', 'route' => 'admin.journals.index', 'permission' => Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Laporan Akuntansi', 'route' => 'admin.ledger-report.index', 'permission' => Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Laporan Penghasilan Komprehensif', 'route' => 'admin.profit-loss.index', 'permission' => Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Neraca', 'route' => 'admin.balance-sheet.index', 'permission' => Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                ],
            ],
            [
                'key' => 'kantin',
                'label' => 'Kantin',
                'icon' => 'store',
                'items' => [
                    ['label' => 'Kasir Kantin', 'route' => 'canteen.index', 'permission' => Permission::CanteenPos->value, 'feature' => Feature::Wallet],
                    ['label' => 'Saldo Siswa', 'route' => 'admin.wallets.index', 'permission' => Permission::WalletManage->value, 'feature' => Feature::Wallet],
                    ['label' => 'Riwayat Isi Saldo', 'route' => 'admin.wallet-topups.index', 'permission' => Permission::WalletTopup->value.'|'.Permission::WalletManage->value, 'feature' => Feature::Wallet],
                    ['label' => 'Kategori Menu', 'route' => 'admin.canteen-categories.index', 'permission' => Permission::WalletManage->value, 'feature' => Feature::Wallet],
                    ['label' => 'Daftar Menu', 'route' => 'admin.canteen-products.index', 'permission' => Permission::WalletManage->value, 'feature' => Feature::Wallet],
                ],
            ],
            [
                'key' => 'fasilitas',
                'label' => 'Fasilitas',
                'icon' => 'package',
                'items' => [
                    ['section' => 'Sarana', 'label' => 'Inventaris', 'route' => 'admin.inventory.index', 'permission' => $settings],
                    ['section' => 'Perpustakaan', 'label' => 'Katalog Buku', 'route' => 'admin.books.index', 'permission' => $settings],
                    ['label' => 'Kategori Buku', 'route' => 'admin.book-categories.index', 'permission' => $settings],
                    ['label' => 'Peminjaman Buku', 'route' => 'admin.book-loans.index', 'permission' => $settings],
                    ['section' => 'Koperasi', 'label' => 'Atribut Koperasi', 'route' => 'admin.cooperative-products.index', 'permission' => Permission::CooperativeManage->value, 'feature' => Feature::Billing],
                    ['label' => 'Penjualan Koperasi', 'route' => 'admin.cooperative-sales.index', 'permission' => Permission::CooperativeManage->value, 'feature' => Feature::Billing],
                    ['section' => 'Antar-Jemput', 'label' => 'Kendaraan Antar-Jemput', 'route' => 'admin.transport-vehicles.index', 'permission' => $settings],
                    ['label' => 'Rute Antar-Jemput', 'route' => 'admin.transport-routes.index', 'permission' => $settings],
                ],
            ],
            [
                'key' => 'helpdesk',
                'label' => 'Pengaduan',
                'icon' => 'life-buoy',
                'items' => [
                    ['label' => 'Buat Pengaduan', 'route' => 'admin.helpdesk.create', 'permission' => $staff, 'not_for' => [Role::UnitHead->value]],
                    ['label' => 'Tanggapi Pengaduan', 'route' => 'admin.helpdesk.index', 'permission' => $settings.'|'.Permission::HelpdeskRespond->value],
                ],
            ],
            [
                'key' => 'website',
                'label' => 'Website Sekolah',
                'icon' => 'globe',
                'items' => [
                    ['label' => 'Halaman', 'route' => 'admin.website.pages.index', 'permission' => Permission::WebsiteManage->value],
                    ['label' => 'Berita & Artikel', 'route' => 'admin.website.posts.index', 'permission' => Permission::WebsiteManage->value],
                    ['label' => 'Agenda', 'route' => 'admin.website.events.index', 'permission' => Permission::WebsiteManage->value],
                    ['label' => 'Galeri', 'route' => 'admin.website.gallery.index', 'permission' => Permission::WebsiteManage->value],
                    ['label' => 'Unduhan', 'route' => 'admin.website.downloads.index', 'permission' => Permission::WebsiteManage->value],
                    ['label' => 'Menu Website', 'route' => 'admin.website.menus.index', 'permission' => Permission::WebsiteManage->value],
                    ['label' => 'SEO', 'route' => 'admin.website.seo.edit', 'permission' => Permission::WebsiteManage->value],
                ],
            ],
            [
                'key' => 'laporan',
                'label' => 'Laporan',
                'icon' => 'chart-column',
                'items' => [
                    ['section' => 'Keuangan', 'label' => 'Proyeksi Pemasukan', 'route' => 'admin.reports.finance.projection', 'permission' => $finance, 'feature' => Feature::Billing],
                    ['label' => 'Tunggakan', 'route' => 'admin.reports.finance.arrears', 'permission' => $finance, 'feature' => Feature::Billing],
                    ['label' => 'Arus Kas', 'route' => 'admin.reports.finance.cashflow', 'permission' => Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Kas BOS', 'route' => 'admin.reports.finance.bos', 'permission' => Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Kas ZIS', 'route' => 'admin.reports.finance.zis', 'permission' => Permission::CashBookView->value.'|'.Permission::CashBookManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Rekap Penggajian', 'route' => 'admin.reports.finance.payroll', 'permission' => Permission::PayrollManage->value, 'feature' => Feature::CashBook],
                    ['label' => 'Transaksi Kantin', 'route' => 'admin.reports.canteen.index', 'permission' => $reports, 'feature' => Feature::Wallet, 'not_for' => [Role::Counselor->value]],
                    ['label' => 'Penjualan Koperasi & Seragam', 'route' => 'admin.reports.cooperative.index', 'permission' => $reports.'|'.Permission::CooperativeManage->value, 'feature' => Feature::Billing, 'not_for' => [Role::Counselor->value]],
                    ['section' => 'Akademik & Kesiswaan', 'label' => 'Leger Nilai', 'route' => 'admin.reports.ledger.index', 'permission' => $reports, 'not_for' => [Role::Counselor->value]],
                    ['label' => 'Absensi Siswa', 'route' => 'admin.reports.index', 'permission' => $reports.'|'.Permission::AttendanceView->value, 'feature' => Feature::Attendance, 'homeroom_only' => true],
                    ['label' => 'Izin & Sakit Siswa', 'route' => 'admin.reports.student-leaves.index', 'permission' => $reports, 'feature' => Feature::Attendance],
                    ['label' => 'Poin BK', 'route' => 'admin.reports.behavior.index', 'permission' => $reports, 'feature' => Feature::Behavior],
                    ['label' => 'Rekap Bulanan Adab', 'route' => 'admin.behavior.monthly-recap.index', 'permission' => $reports.'|'.Permission::BehaviorView->value.'|'.Permission::CbtTeach->value, 'feature' => Feature::Behavior, 'homeroom_only' => true, 'not_for' => [Role::Treasurer->value, Role::FoundationAdvisor->value]],
                    ['label' => 'Mutabaah Ibadah', 'route' => 'admin.reports.habits.index', 'permission' => $reports, 'feature' => Feature::Habits, 'not_for' => [Role::Counselor->value]],
                    ['label' => 'Hafalan & PIB', 'route' => 'admin.reports.quran.index', 'permission' => $reports, 'feature' => Feature::Quran, 'not_for' => [Role::Counselor->value]],
                    ['section' => 'Operasional', 'label' => 'Rekap Absensi Pegawai', 'route' => 'admin.reports.staff-attendance.index', 'permission' => $reports, 'not_for' => [Role::Counselor->value]],
                    ['label' => 'Pendaftar PPDB', 'route' => 'admin.ppdb.report', 'permission' => $reports, 'not_for' => [Role::Counselor->value]],
                    ['label' => 'Hunian Asrama', 'route' => 'admin.reports.dormitory.index', 'permission' => $reports, 'not_for' => [Role::Counselor->value]],
                    ['label' => 'Perpustakaan', 'route' => 'admin.reports.library.index', 'permission' => $reports, 'not_for' => [Role::Counselor->value]],
                ],
            ],
            [
                'key' => 'pengaturan',
                'label' => 'Pengaturan',
                'icon' => 'settings',
                'items' => [
                    ['section' => 'Sekolah', 'label' => 'Unit Sekolah', 'route' => 'admin.settings.units.index', 'permission' => Permission::UnitsManage->value],
                    ['label' => 'Identitas Sekolah', 'route' => 'admin.settings.identity.edit', 'permission' => $settings],
                    ['label' => 'Kop Surat', 'route' => 'admin.settings.letterhead.edit', 'permission' => $settings],
                    ['label' => 'Tampilan', 'route' => 'admin.settings.appearance.edit', 'permission' => $settings],
                    ['label' => 'Kunci Fitur', 'route' => 'admin.settings.features.edit', 'permission' => $settings],
                    ['label' => 'Penilaian Karakter', 'route' => 'admin.settings.character.edit', 'permission' => $settings, 'feature' => Feature::Attitude],
                    ['section' => 'Integrasi', 'label' => 'Payment Gateway', 'route' => 'admin.settings.payment-gateway', 'permission' => $settings],
                    ['label' => 'WhatsApp', 'route' => 'admin.settings.whatsapp', 'permission' => $settings],
                    ['section' => 'Data & Keamanan', 'label' => 'Impor Data', 'route' => 'admin.settings.import', 'permission' => $settings],
                    ['label' => 'Cadangan Data', 'route' => 'admin.settings.backup', 'permission' => $settings],
                    ['label' => 'Log Aktivitas', 'route' => 'admin.reports.audit.index', 'permission' => Permission::AuditView->value],
                ],
            ],
        ];
    }
}
