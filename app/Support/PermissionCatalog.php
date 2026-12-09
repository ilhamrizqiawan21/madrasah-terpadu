<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Permission as P;

/**
 * Susunan izin untuk halaman Peran & Hak Akses: dikelompokkan seperti sidebar, tiap fitur punya
 * kolom "Lihat" dan/atau "Kelola" (keputusan pemilik 2026-11-28). Setiap kasus Permission muncul
 * tepat satu kali (dijaga tes).
 *
 * @phpstan-type CatalogRow array{label: string, view: ?P, manage: ?P}
 */
final class PermissionCatalog
{
    /**
     * @return list<array{label: string, rows: list<CatalogRow>}>
     */
    public static function groups(): array
    {
        return [
            ['label' => 'Pengguna', 'rows' => [
                self::row('Guru & Staf', P::UsersView, P::UsersManage),
                self::row('Siswa', P::StudentsView, P::StudentsManage),
                self::row('Orang Tua / Wali', null, P::GuardiansManage),
                self::row('Penerimaan Siswa (PPDB)', P::PpdbView, null),
                self::row('Tinjau kenaikan kelas & kelulusan', null, P::StudentsReview),
            ]],
            ['label' => 'Akademik', 'rows' => [
                self::row('Tahun Ajaran', null, P::AcademicYearsManage),
                self::row('Rombel', null, P::ClassroomsManage),
                self::row('Unggah modul ajar (RPP)', null, P::TeachingModulesUpload),
                self::row('Supervisi modul ajar', null, P::TeachingModulesReview),
                self::row('Booking ruangan & lab', null, P::RoomsBook),
            ]],
            ['label' => 'E-Learning', 'rows' => [
                self::row('Ujian milik sendiri', P::CbtView, P::CbtTeach),
                self::row('Semua ujian, mapel & penugasan guru', null, P::CbtManage),
                self::row('Nilai rapor mapel yang diajar', P::GradesView, P::GradesInput),
                self::row('Pantau progres nilai, leger & rapor semua kelas', P::GradesMonitor, null),
                self::row('Semua nilai rapor, buka kunci & pengaturan cetak', null, P::GradesManage),
            ]],
            ['label' => 'Absensi', 'rows' => [
                self::row('Kehadiran & izin siswa', P::AttendanceView, P::AttendanceManage),
                self::row('Scan kartu di gerbang', null, P::AttendanceScan),
                self::row('Buku tamu & mesin sidik jari', null, P::FrontDeskManage),
                self::row('Ubah kalender sekolah', null, P::CalendarManage),
            ]],
            ['label' => 'Kesiswaan & Asrama', 'rows' => [
                self::row('Buku Saku BK (catatan perilaku)', P::BehaviorView, P::BehaviorRecord),
                self::row('Batalkan catatan perilaku', null, P::BehaviorVoid),
                self::row('Tata tertib & poin', null, P::PointRulesManage),
                self::row('Tindak lanjut BK', null, P::ThresholdsManage),
                self::row('Persetujuan reward', null, P::RewardsApprove),
                self::row('Item mutabaah', null, P::HabitsManage),
                self::row('Verifikasi mutabaah', null, P::HabitsVerify),
                self::row('Setoran hafalan & PIB', P::QuranView, P::QuranRecord),
                self::row('Target, rubrik & daftar hafalan', null, P::QuranManage),
                self::row('Penilaian karakter', P::AttitudeView, P::AttitudeLock),
                self::row('Persetujuan penilaian karakter', null, P::AttitudeApprove),
                self::row('Catatan konseling & surat panggilan', P::CounselingView, P::CounselingManage),
                self::row('Tanggapi pengaduan unit', null, P::HelpdeskRespond),
            ]],
            ['label' => 'Website Sekolah', 'rows' => [
                self::row('Menu, halaman, agenda, berita, galeri, unduhan & SEO situs', null, P::WebsiteManage),
            ]],
            ['label' => 'Akuntansi & Kas', 'rows' => [
                self::row('Pos akun, buku kas, pemasukan lain, BOS & ZIS', P::CashBookView, P::CashBookManage),
                self::row('Penggajian pegawai & master tarif JP', null, P::PayrollManage),
                self::row('Presensi guru per JP & guru pengganti', null, P::TeachingSessionsManage),
                self::row('Lepas & ambil JP pengganti (guru)', null, P::TeachingSessionsClaim),
            ]],
            ['label' => 'Keuangan Siswa', 'rows' => [
                self::row('Jenis & tarif biaya, diskon', null, P::FeeTypesManage),
                self::row('Daftar siswa bersaudara', P::SiblingsView, null),
                self::row('Tagihan', P::InvoicesView, P::InvoicesIssue),
                self::row('Penyesuaian & pembatalan tagihan', null, P::InvoicesAdjust),
                self::row('Kasir sekolah', null, P::PaymentsReceive),
                self::row('Koperasi: barang & penjualan seragam/atribut', null, P::CooperativeManage),
                self::row('Pembalikan pembayaran', null, P::PaymentsReverse),
                self::row('Bukti transfer & pembayaran online', null, P::PaymentsReconcile),
            ]],
            ['label' => 'Kantin', 'rows' => [
                self::row('Kasir kantin', null, P::CanteenPos),
                self::row('Isi saldo tunai', null, P::WalletTopup),
                self::row('Saldo siswa & koreksi', null, P::WalletManage),
            ]],
            ['label' => 'Laporan', 'rows' => [
                self::row('Semua laporan & ekspor', P::ReportsView, null),
            ]],
            ['label' => 'Pengaturan', 'rows' => [
                self::row('Unit sekolah & jam absensi', null, P::UnitsManage),
                self::row('Identitas, tampilan & kunci fitur', null, P::SettingsManage),
                self::row('Log aktivitas', P::AuditView, null),
            ]],
        ];
    }

    /**
     * Izin "Lihat" yang wajib menyertai izin "Kelola" pada baris yang sama.
     *
     * @return array<string, string> manage => view
     */
    public static function impliedViews(): array
    {
        $map = [];

        foreach (self::groups() as $group) {
            foreach ($group['rows'] as $row) {
                if ($row['view'] !== null && $row['manage'] !== null) {
                    $map[$row['manage']->value] = $row['view']->value;
                }
            }
        }

        return $map;
    }

    /**
     * @return CatalogRow
     */
    private static function row(string $label, ?P $view, ?P $manage): array
    {
        return ['label' => $label, 'view' => $view, 'manage' => $manage];
    }
}
