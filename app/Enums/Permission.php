<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Application permissions per module.
 * Mapped to roles in RolesAndPermissionsSeeder according to docs/PRD.md §3.
 */
enum Permission: string
{
    case SettingsManage = 'settings.manage';
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case UnitsManage = 'units.manage';
    case AcademicYearsManage = 'academic_years.manage';
    case ClassroomsManage = 'classrooms.manage';
    case TeachingModulesUpload = 'teaching_modules.upload';
    case TeachingModulesReview = 'teaching_modules.review';
    case RoomsBook = 'rooms.book';
    case CashBookView = 'cash_book.view';
    case CashBookManage = 'cash_book.manage';
    case PayrollManage = 'payroll.manage';
    case TeachingSessionsManage = 'teaching_sessions.manage';
    case TeachingSessionsClaim = 'teaching_sessions.claim';
    case CooperativeManage = 'cooperative.manage';
    case WebsiteManage = 'website.manage';
    case StudentsView = 'students.view';
    case StudentsManage = 'students.manage';
    case PpdbView = 'ppdb.view';
    case GuardiansManage = 'guardians.manage';

    case AttendanceView = 'attendance.view';
    case AttendanceScan = 'attendance.scan';
    case AttendanceManage = 'attendance.manage';
    case FrontDeskManage = 'front_desk.manage';
    case HelpdeskRespond = 'helpdesk.respond';
    case StudentsReview = 'students.review';
    case CounselingManage = 'counseling.manage';
    case CounselingView = 'counseling.view';
    case CalendarManage = 'calendar.manage';

    case FeeTypesManage = 'fee_types.manage';
    case SiblingsView = 'siblings.view';
    case InvoicesView = 'invoices.view';
    case InvoicesIssue = 'invoices.issue';
    case InvoicesAdjust = 'invoices.adjust';
    case PaymentsReceive = 'payments.receive';
    case PaymentsReverse = 'payments.reverse';
    case PaymentsReconcile = 'payments.reconcile';

    case CanteenPos = 'canteen.pos';
    case WalletTopup = 'wallet.topup';
    case WalletManage = 'wallet.manage';

    case BehaviorView = 'behavior.view';
    case BehaviorRecord = 'behavior.record';
    case BehaviorVoid = 'behavior.void';
    case PointRulesManage = 'point_rules.manage';
    case ThresholdsManage = 'thresholds.manage';
    case RewardsApprove = 'rewards.approve';

    case HabitsManage = 'habits.manage';
    case HabitsVerify = 'habits.verify';

    case QuranView = 'quran.view';
    case QuranRecord = 'quran.record';
    case QuranManage = 'quran.manage';

    case AttitudeView = 'attitude.view';
    case AttitudeLock = 'attitude.lock';
    case AttitudeApprove = 'attitude.approve';

    case CbtView = 'cbt.view';
    case CbtTeach = 'cbt.teach';
    case CbtManage = 'cbt.manage';

    // E-Rapor format RDM (ADR-043)
    case GradesView = 'grades.view';
    case GradesInput = 'grades.input';
    case GradesManage = 'grades.manage';
    case GradesMonitor = 'grades.monitor';

    case ReportsView = 'reports.view';
    case AuditView = 'audit.view';

    public function label(): string
    {
        return match ($this) {
            self::SettingsManage => 'Kelola pengaturan',
            self::UsersView => 'Lihat daftar guru, staf, dan wali',
            self::UsersManage => 'Kelola pengguna staf',
            self::UnitsManage => 'Kelola unit sekolah',
            self::AcademicYearsManage => 'Kelola tahun ajaran',
            self::ClassroomsManage => 'Kelola rombel',
            self::TeachingModulesUpload => 'Unggah modul ajar',
            self::TeachingModulesReview => 'Supervisi modul ajar',
            self::RoomsBook => 'Booking ruangan & lab',
            self::CashBookView => 'Lihat buku kas, laporan akuntansi, BOS & ZIS',
            self::CashBookManage => 'Kelola buku kas, BOS & ZIS',
            self::PayrollManage => 'Kelola penggajian',
            self::TeachingSessionsManage => 'Kelola presensi guru per JP & pengganti',
            self::TeachingSessionsClaim => 'Lepas & ambil JP pengganti',
            self::CooperativeManage => 'Kelola koperasi & penjualan seragam',
            self::WebsiteManage => 'Kelola situs sekolah',
            self::StudentsView => 'Lihat data siswa',
            self::StudentsManage => 'Kelola data siswa',
            self::PpdbView => 'Pantau penerimaan siswa (PPDB)',
            self::GuardiansManage => 'Kelola data wali',
            self::AttendanceView => 'Lihat presensi',
            self::AttendanceScan => 'Scan presensi gerbang',
            self::AttendanceManage => 'Kelola presensi dan izin',
            self::FrontDeskManage => 'Buku tamu dan log mesin sidik jari',
            self::HelpdeskRespond => 'Tanggapi pengaduan di unitnya',
            self::StudentsReview => 'Tinjau kenaikan kelas dan kelulusan (hanya lihat)',
            self::CounselingManage => 'Catat konseling dan surat panggilan orang tua',
            self::CounselingView => 'Lihat catatan konseling (rahasia)',
            self::CalendarManage => 'Ubah kalender sekolah',
            self::FeeTypesManage => 'Kelola jenis tagihan',
            self::SiblingsView => 'Lihat daftar siswa bersaudara',
            self::InvoicesView => 'Lihat tagihan',
            self::InvoicesIssue => 'Terbitkan tagihan',
            self::InvoicesAdjust => 'Sesuaikan atau batalkan tagihan',
            self::PaymentsReceive => 'Terima pembayaran kasir',
            self::PaymentsReverse => 'Balikkan pembayaran kasir',
            self::PaymentsReconcile => 'Rekonsiliasi pembayaran online',
            self::CanteenPos => 'Operasikan POS kantin',
            self::WalletTopup => 'Isi saldo tunai dompet',
            self::WalletManage => 'Kelola dompet dan koreksi kantin',
            self::BehaviorView => 'Lihat catatan perilaku',
            self::BehaviorRecord => 'Catat perilaku siswa',
            self::BehaviorVoid => 'Batalkan catatan perilaku',
            self::PointRulesManage => 'Kelola aturan poin',
            self::ThresholdsManage => 'Kelola ambang tindakan BK',
            self::RewardsApprove => 'Setujui penukaran reward',
            self::HabitsManage => 'Kelola item pembiasaan',
            self::HabitsVerify => 'Verifikasi pembiasaan siswa',
            self::QuranView => 'Lihat progres hafalan dan PIB',
            self::QuranRecord => 'Input setoran hafalan dan PIB',
            self::QuranManage => 'Kelola target dan rubrik hafalan',
            self::AttitudeView => 'Lihat nilai sikap',
            self::AttitudeLock => 'Koreksi dan kunci nilai sikap',
            self::AttitudeApprove => 'Setujui nilai sikap final',
            self::CbtView => 'Lihat mapel, penugasan, dan ujian CBT',
            self::CbtTeach => 'Kelola ujian dan soal pada penugasan sendiri',
            self::CbtManage => 'Kelola mapel, penugasan guru, dan semua ujian CBT',
            self::GradesView => 'Lihat nilai rapor',
            self::GradesInput => 'Isi nilai rapor',
            self::GradesManage => 'Kelola semua nilai rapor & kunci',
            self::GradesMonitor => 'Pantau nilai & rapor semua kelas (hanya lihat)',
            self::ReportsView => 'Lihat dan ekspor laporan',
            self::AuditView => 'Lihat jejak audit',
        };
    }
}
