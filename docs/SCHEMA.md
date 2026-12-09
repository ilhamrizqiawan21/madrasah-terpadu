# SCHEMA — Rancangan Database

Status: **rancangan Fase 0**. Tabel dibuat bertahap oleh tugas di `TODO.md` (kolom "Dibuat di"). Setiap migration baru wajib memperbarui dokumen ini di commit yang sama.

Konvensi:

- Nama tabel & kolom Bahasa Inggris, `snake_case`, jamak untuk tabel.
- PK `id` (bigint). FK `<tabel_tunggal>_id` dengan `constrained()`; default `restrictOnDelete()` (data keuangan/poin tidak boleh ikut terhapus).
- **Uang** disimpan sebagai `unsignedBigInteger`/`bigInteger` dalam **rupiah utuh** (tanpa desimal). Tidak pernah `float`/`decimal` untuk rupiah.
- Waktu disimpan UTC (`timestamp`), ditampilkan WITA. Tanggal bisnis (hari sekolah) memakai kolom `date` yang dihitung dalam WITA.
- Enum disimpan sebagai `string(32)` + PHP backed enum (bukan enum DB), agar portabel SQLite/MySQL.
- Tabel ledger (`*_entries`) **append-only**: tidak ada `updated_at`, tidak ada update/delete dari aplikasi.
- Soft delete hanya untuk data induk (`students`, `guardians`, `users`). Data transaksi tidak pernah dihapus.

## Peta relasi (ringkas)

```mermaid
erDiagram
  units ||--o{ classrooms : has
  academic_years ||--o{ classrooms : has
  classrooms ||--o{ enrollments : has
  students ||--o{ enrollments : has
  students }o--o{ guardians : "guardian_student"
  users ||--o| guardians : "login wali"
  students ||--o{ student_cards : has
  students ||--o{ gate_scans : has
  students ||--o{ attendance_days : has
  students ||--o{ invoices : billed
  fee_types ||--o{ invoices : type
  billing_runs ||--o{ invoices : created
  invoices ||--o{ payment_allocations : paid_by
  payments ||--o{ payment_allocations : allocates
  payment_orders ||--o{ payment_order_items : contains
  payment_orders ||--o| payments : results_in
  students ||--|| wallets : owns
  wallets ||--o{ wallet_entries : ledger
  students ||--o{ canteen_vouchers : holds
  point_rules ||--o{ behavior_records : applied
  students ||--o{ behavior_records : has
  students ||--o{ point_entries : ledger
  reward_offers ||--o{ reward_redemptions : redeemed
  habit_items ||--o{ habit_logs : logged
  students ||--o{ memorization_records : setoran
  students ||--o{ character_assessments : semester
```

---

## A. Inti dan data induk (Fase 1–2)

T-2420 menambahkan `users.guardian_whatsapp_allowed` (boolean, bawaan `false`), `units.school_phone` (string 25, nullable), dan `extracurriculars.schedule` (string 160, nullable) melalui migrasi `2026_12_05_170001`. Pengaturan `identity.guardian_service_hours` menyimpan teks jam layanan (maks. 120 karakter).

### `users` (starter kit, diubah T-102)

Tambah: `username string(50) unique nullable`, `phone string(20) unique nullable`, `is_active bool default true`, `last_login_at timestamp null`, `deleted_at`.
`email` menjadi nullable (wali sering tidak punya email). Login dengan username/phone/NIS (lihat T-103).

### `roles`, `permissions`, `model_has_roles`, ... (spatie, sudah dipublish ✅)

### `settings` (T-201 ✅)

`key string(100) unique`, `value json null`, `updated_by → users null` (null on delete), timestamps. Diakses hanya lewat `App\Services\Settings\SettingsRepository`: semua kunci dibaca sekaligus dan di-cache (`settings.values`), cache dibuang setelah commit, perubahan diaudit (`settings_updated`, hanya kunci yang berubah).
Kunci yang diizinkan = enum `App\Enums\SettingKey` (kunci lain ditolak): `identity.app_name`, `identity.foundation_name`, `identity.address`, `identity.phone` (dinormalisasi `08…`), `identity.email`, `identity.logo_path`, `identity.favicon_path` (jalur di disk privat `local`, folder `branding/`), `appearance.primary_color` (hex `#RRGGBB` tervalidasi kontras WCAG AA). Tanpa baris → nilai bawaan dari `config('app.name')` / `config('sekolah.foundation_name')`.

### `audit_logs` (T-105)

`user_id → users null`, `action string(32)` (`created|updated|deleted|reversed|login_failed|...`), `subject_type string`, `subject_id bigint null`,
`before json null`, `after json null`, `ip string(45) null`, `user_agent string(255) null`, `created_at`. Indeks: (`subject_type`,`subject_id`), (`user_id`,`created_at`).

### `units` (T-202 ✅)

`code string(10) unique` (MI/RA/TPQ, huruf besar + angka), `name string(100)`, `head_user_id → users null` (null on delete; diisi di T-209), `attendance_settings json`, `is_active bool default true`, timestamps.
`attendance_settings` = `{check_in_opens_at, late_after, absent_after, check_out_opens_at}` format `H:i` WITA (`App\Support\AttendanceHours`); urutan wajib masuk < terlambat < alpa dan pulang > terlambat. Unit tidak dihapus, hanya dinonaktifkan. `UnitSeeder` (dipanggil `ProductionSeeder`) membuat MI/RA/TPQ dengan jam bawaan `config('sekolah.attendance.defaults')` tanpa menimpa unit yang sudah ada.

### `academic_years` (T-203 ✅)

`name string(9)` (2026/2027, dua tahun berurutan), `semester string(6)` (`ganjil|genap`, enum `App\Enums\Semester`), `starts_on date`, `ends_on date` (> `starts_on`), `is_active bool default false`, timestamps. Unik (`name`,`semester`), indeks `is_active`.
Maks satu aktif dijaga `AcademicYearService::activate` (lock baris + transaksi) + tes. Tahun ajaran aktif atau yang sudah dipakai rombel tidak dapat dihapus (`AcademicYearGuardException`; FK `classrooms.academic_year_id` juga restrict).

### `school_calendar_days` (T-505)

`unit_id → units null` (null = semua unit), `date`, `type string` (`holiday|event`), `title`. Unik (`unit_id`,`date`).

### `classrooms` (rombel, T-204 ✅)

`unit_id → units` (restrict on delete), `academic_year_id → academic_years` (restrict on delete), `grade string(10)` (1–6, A/B, jilid; teks bebas), `name string(30)` (1-A), `homeroom_teacher_id → users null` (null on delete), `is_active bool default true`, timestamps. Unik (`academic_year_id`,`unit_id`,`name`).
Ditulis hanya lewat `App\Services\Classrooms\ClassroomService` (audit `created|updated|activated|deactivated|copied`). Wali kelas wajib pengguna aktif berperan `guru` (`ClassroomService::homeroomCandidates()`). Rombel tidak dihapus, hanya dinonaktifkan; unit & tahun ajaran rombel tidak bisa dipindah lewat ubah.
"Salin dari tahun lain" (`copyFromYear`): menyalin rombel **aktif** satu unit dari tahun ajaran sumber ke tujuan, melewati nama yang sudah ada (tanpa beda huruf besar/kecil), wali kelas ikut hanya bila masih guru aktif; satu entri audit `copied` berisi jumlah disalin/dilewati.

### `students` (T-205 ✅)

`unit_id`, `user_id → users unique nullable` (akun siswa resmi), `welcome_seen_at datetime nullable` (sapaan konversi sudah ditutup), `nis string(20) unique`, `nisn string(20) unique nullable`, `name`, `nickname string(30) null` (dipakai di notifikasi), `gender string(1)`,
`birth_place null`, `birth_date null`, `address text null`, `photo_path null`, `status string` (`active|graduated|moved|inactive`), timestamps, `deleted_at`.
Indeks: (`unit_id`,`status`), (`name`). FK `unit_id` → `units` restrict. `gender` = `L|P` (enum `Gender`), `status` = enum `StudentStatus`. Foto: JPEG ≤ 300 KB, sisi terpanjang 600 px, di disk privat `local` `students/photos/<acak>.jpg`, disajikan lewat rute berizin `admin.students.photo`. Siswa tidak dihapus dari UI (status nonaktif); NIS/NISN unik termasuk baris terhapus lunak.

### `enrollments` (T-205 ✅)

`student_id`, `classroom_id`, `academic_year_id`, timestamps. Unik (`student_id`,`academic_year_id`); indeks (`classroom_id`,`academic_year_id`). Semua FK restrict. Rombel aktif siswa = enrollment tahun ajaran aktif. Pindah rombel di tahun yang sama memperbarui baris itu dengan audit `enrollment_moved` (sebelum/sesudah rombel); baris tahun lain tidak disentuh (riwayat).

### `student_mutations` (T-212 ✅) — append-only

`student_id → students` (restrict on delete), `type string(20)` (`in|out|graduated`, enum `App\Enums\MutationType`), `mutated_on date`, `school_name string(120) null`, `reason string(255)`, `recorded_by → users` (restrict on delete), `created_at`. Indeks: (`student_id`,`mutated_on`), (`type`,`mutated_on`). Ditulis hanya lewat `StudentMutationService` / `StudentPromotionService`.

### `guardians` (T-206 ✅)

`user_id → users unique` (restrict), `name`, `phone string(20)`, `relation string(10)` default `wali` (`ayah|ibu|wali`, enum `GuardianRelation`), `address text null`, timestamps, `deleted_at`. Indeks (`name`).
Akun login: `users.username` = `users.phone` = `guardians.phone` (nomor HP ternormalisasi `PhoneNumber::normalize`), peran `wali`, kata sandi awal acak (`InitialPassword`) hanya di-hash; tampil sekali lewat flash `credentials` dan dicetak sebagai "surat akun wali" dari browser. Tanpa paksa ganti kata sandi (ADR-015).
Ditulis hanya lewat `App\Services\Guardians\GuardianService` (audit `created|updated|children_linked|activated|deactivated|password_reset`; tanpa alamat dan kata sandi). Nomor HP milik akun yang sudah wali → anak ditautkan ke wali itu; milik akun staf → akun itu diberi peran `wali` dan tetap memakai kata sandinya (reset/nonaktif akun bersama hanya lewat Pengguna staf). Wali tidak dihapus: akun dinonaktifkan (`users.is_active`).

### `guardian_student` (T-206 ✅)

`id`, `guardian_id` (restrict), `student_id` (restrict), `relation string(10)`, `is_primary bool`. Unik (`guardian_id`,`student_id`); indeks (`student_id`,`is_primary`). Tepat satu wali utama per siswa dijaga `GuardianService` dalam transaksi (baris siswa terkait dikunci): menandai utama mencabut tanda wali lain; siswa yang kehilangan wali utama mendapat wali tertua lain yang tersisa. `relation` = hubungan wali saat ditautkan. Login NIS memetakan ke wali utama (FortifyServiceProvider).

### `staff_profiles` (T-209 ✅)

`user_id → users unique` (restrict), `unit_id → units null` (null on delete), `nip string(30) null`, `position string(80) null`, timestamps. Penugasan wali kelas lewat `classrooms.homeroom_teacher_id`. Ditulis lewat `StaffUserService`.

## B. Notifikasi (Fase 4)

### `notifications` (bawaan Laravel, T-402 ✅)

`id uuid primary`, `type`, `notifiable` (morphs ke `users`), `data text`, `read_at timestamp null`, timestamps. Indeks: (`notifiable_type`,`notifiable_id`,`read_at`).

### `push_subscriptions` (dari paket webpush, T-401 ✅)

Dipublish dari `laravel-notification-channels/webpush`; relasi polimorfik `subscribable` ke `users` (`HasPushSubscriptions`). Endpoint 404/410 dihapus otomatis oleh `WebPushChannel`.

### `notification_preferences` (T-403 ✅)

`user_id → users` (restrict), `category string(20)`, `enabled bool default true`, timestamps. Unik (`user_id`,`category`). Tidak ada baris = aktif. Kategori `billing` & `account` selalu aktif (`NotificationPreferenceService`).

## C. Presensi (Fase 5)

### `student_cards` (T-501)

`student_id`, `token_hash string(64) unique`, `issued_at`, `revoked_at null`, `issued_by → users`. Paling banyak satu kartu aktif per siswa (dijaga Service).

### `gate_scans` (T-502) — append-only

`student_id`, `scanned_at timestamp`, `school_date date`, `direction string` (`in|out`), `result string` (`on_time|late|check_out|duplicate|outside_hours`), `device_label string(50) null`, `scanned_by → users`, `created_at`.
Indeks: (`school_date`,`student_id`), (`scanned_at`).

### `attendance_days` (T-502)

`student_id`, `school_date date`, `status string` (`present|late|excused|sick|absent`), `checked_in_at null`, `checked_out_at null`, `leave_request_id null`, `decided_by string` (`scan|leave|system|manual`), timestamps.
Unik (`student_id`,`school_date`). Indeks (`school_date`,`status`).

### `leave_requests` (T-506)

`student_id`, `requested_by → users`, `type string` (`sick|excused`), `starts_on date`, `ends_on date`, `reason text`, `attachment_path null`, `status string` (`pending|approved|rejected`), `decided_by null`, `decided_at null`, `decision_note null`, timestamps.

## D. Keuangan sekolah (Fase 6)

_Syarat ujian (ADR-016): lihat `exam_periods`, `exam_period_requirements`, `exam_eligibility_overrides` di akhir bagian D._

### `fee_types` (T-601)

`unit_id null`, `name`, `category string(30)` (SPP, Uang Pangkal, Kegiatan, ...), `recurrence string` (`monthly|once`), `default_amount bigint`, `is_active`, timestamps.

### `billing_runs` (T-602)

`fee_type_id`, `target_type string` (`unit|grade|classroom|students`), `target_payload json` (id terpilih), `period_from date null`, `period_to date null`, `due_day tinyint null` / `due_date date null`,
`amount bigint`, `created_by`, `invoice_count int`, `total_amount bigint`, `created_at`.

### `invoices` (T-602, ADR-070)

`student_id`, `fee_type_id`, `billing_run_id null`, `period date null` (tanggal 1 bulan tagihan; null untuk `once`), `description`, `amount bigint` (nominal awal), `adjustment_total bigint default 0`,
`paid_total bigint default 0`, `due_date date`, `status string` (`unpaid|partial|paid|cancelled`), `cancelled_reason null`, `deleted_at null`, `deleted_by → users null`, `delete_reason text null`, `active_period date virtual` (`CASE WHEN deleted_at IS NULL THEN period ELSE NULL END`), timestamps.
**Unik (`student_id`,`fee_type_id`,`active_period`)** — mencegah tagihan aktif ganda sekaligus mengizinkan penerbitan ulang bila tagihan lama berada di recycle bin (`deleted_at IS NOT NULL`).
Indeks (`status`,`due_date`), (`student_id`,`status`), (`deleted_at`). Sisa = `amount - adjustment_total - paid_total` (dihitung, tidak disimpan).

### `invoice_adjustments` (T-604) — append-only

`invoice_id`, `type string` (`discount|waiver|correction`), `amount bigint` (positif mengurangi tagihan), `reason`, `created_by`, `created_at`.

### `payments` (T-605)

`student_id`, `method string` (`cash|transfer|midtrans`), `amount bigint`, `paid_at`, `received_by → users null`, `payment_order_id null unique`, `reference string null`,
`receipt_number string unique`, `reversed_at null`, `reversal_reason null`, `reversed_by null`, `created_at`.

### `payment_allocations` (T-605)

`payment_id`, `invoice_id`, `amount bigint`. Unik (`payment_id`,`invoice_id`).

### `exam_periods` (T-611, ADR-016)

`unit_id`, `name`, `delivery string` (`cbt|paper`), `starts_on date`, `ends_on date`, `status string` (`draft|active|closed`), `created_by → users`, timestamps.

### `exam_period_requirements` (T-611)

`exam_period_id`, `fee_type_id`, `period_until date null` (untuk tagihan bulanan: wajib lunas s.d. bulan ini), `invoice_scope string` (`up_to_period|all_open`). Kelayakan **tidak disimpan**; dihitung `ExamEligibilityResolver` dari `invoices` + overrides.

### `exam_eligibility_overrides` (T-612)

`exam_period_id`, `student_id`, `reason text`, `granted_by → users` (hanya admin), `granted_at`, `revoked_by null`, `revoked_at null`. Unik aktif per (`exam_period_id`,`student_id`). Diaudit.

### Master tunjangan (ADR-073)

- `allowance_types`: `unit_id` (null = semua unit), `name`, `default_amount`, `source` (`manual`|`homeroom`), `is_active`.
- `staff_allowances`: `allowance_type_id`, `staff_profile_id`, `amount` (null = nominal bawaan), `starts_on`, `ends_on` (null = berjalan), `assigned_by`. Diakhiri, tidak dihapus (riwayat).
- `payroll_slip_allowances`: salinan rincian per slip (`payroll_slip_id`, `allowance_type_id` nullable, `name`, `amount`). `payroll_slips.allowance` tetap total tunjangan (tetap profil + rincian).

### Honor JP berdasarkan presensi (ADR-074)

- `jp_rates`: `unit_id` (null = semua unit), `name`, `amount`, `is_active`. "Terapkan" menyalin `amount` ke `staff_profiles.hourly_rate` pegawai terpilih (diaudit).
- `teaching_sessions`: satu JP bertanggal per guru asal: `lesson_schedule_id` (null bila sel dihapus), `session_date`, `classroom_id`, `subject_id`, `lesson_period_id`, `original_teacher_id`, `actual_teacher_id`, `status` (`taught`|`substituted`|`absent`|`open`), `released_at`, `claimed_at`, `recorded_by`, `note`. Unik (`lesson_schedule_id`, `session_date`, `original_teacher_id`). Baris dibuat hanya saat ada tindakan.
- Pengaturan `payroll.honor_basis` (`schedule` bawaan | `presence`); slip dengan `teaching_hours_source = presence` berisi JP yang diajar bulan itu.

## E. Pembayaran online (Fase 7)

### `payment_orders` (T-702)

`order_id string(50) unique` (format `INV-<ulid>` / `TOP-<ulid>`), `purpose string` (`invoices|wallet_topup`), `student_id`, `guardian_id`, `gross_amount bigint`,
`status string` (`pending|paid|expired|failed|cancelled`), `snap_token null`, `snap_redirect_url null`, `expires_at`, `paid_at null`, `midtrans_transaction_id null`,
`payment_type string null`, `last_status_payload json null`, `review_reason string(30) null` (`amount_mismatch|needs_review|overpaid|challenge`, antrean "Perlu ditinjau" T-705/T-707), `reviewed_at null`, `reviewed_by → users null`, timestamps.
Indeks (`status`,`expires_at`), (`student_id`,`created_at`), (`review_reason`,`reviewed_at`). Migration `2026_11_28_000013`. Ditulis lewat `PaymentOrderService` (buat order, `failed` bila Snap gagal) dan pemroses webhook. Satu order = satu siswa; tagihan yang ada di order `pending` belum kedaluwarsa tidak bisa diorder lagi (dikunci `lockForUpdate` pada baris tagihan).

### `payment_order_items` (T-702)

`payment_order_id` (restrict), `invoice_id null` (restrict; null = top-up), `description string(100)`, `amount bigint`. Indeks `invoice_id`.

### `payment_notifications` (T-703) — append-only, log mentah

`order_id string(64) null`, `transaction_status string(30) null`, `status_code string(5) null`, `signature_valid bool`, `payload json`, `processed_at null`, `process_result string(30) null` (`paid|paid_overpaid|paid_needs_review|duplicate|pending|challenge|expired|failed|ignored|needs_review|amount_mismatch|invalid_transition|not_found|unknown_status|unknown_order`), `received_at`. Indeks (`order_id`,`received_at`). Migration `2026_11_28_000014`. Baris tidak pernah dihapus/diubah selain `processed_at`+`process_result` yang diisi sekali oleh `MidtransNotificationProcessor`.

## F. Dompet kantin (Fase 8)

### `wallets` (T-801)

`student_id unique`, `balance bigint default 0` (cache ledger), `daily_limit bigint`, `is_frozen bool default false`, timestamps.

### `wallet_entries` (T-801) — append-only

`wallet_id`, `type string` (`topup|purchase|reversal|adjustment`), `amount bigint` (bertanda), `balance_after bigint`, `idempotency_key string(80) unique`,
`reference_type null`, `reference_id null`, `description string null`, `created_by → users null`, `created_at`. Indeks (`wallet_id`,`created_at`).

### `canteen_transactions` (T-803)

`student_id`, `cashier_id → users`, `client_uuid uuid unique` (dari POS), `total bigint`, `paid_from_vouchers bigint`, `paid_from_wallet bigint`, `items json null`,
`status string` (`completed|reversed`), `reversed_at null`, `reversed_by null`, `reversal_reason null`, `created_at`.

### `canteen_vouchers` (T-904 ✅)

`student_id` (`→ students`, restrict), `reward_redemption_id unique` (`→ reward_redemptions`, restrict), `amount bigint`, `remaining bigint`, `expires_on date`, `created_at`. Indeks (`student_id`, `expires_on`). Ditulis lewat `RewardRedemptionService`.

### `voucher_redemptions` (T-904) — append-only

`canteen_voucher_id`, `canteen_transaction_id`, `amount bigint` (positif pakai, negatif pengembalian saat reversal), `created_at`.

## G. Buku Saku BK dan reward (Fase 9)

### `point_rules` (T-901 ✅)

`unit_id null` (`→ units`, restrict), `code string(30)`, `name string(180)`, `category string(20)` (`violation|achievement|good_deed`), `level string(50) null` (untuk prestasi: sekolah/kecamatan/kabupaten/...), `points smallint unsigned`, `is_active`, timestamps. Unik (`unit_id`,`code`). Ditulis lewat `PointRuleService`.

### `behavior_records` (T-902 ✅)

`student_id` (`→ students`, restrict), `academic_year_id` (`→ academic_years`, restrict), `point_rule_id` (`→ point_rules`, restrict), `category string(20)` (snapshot), `points smallint unsigned` (snapshot), `occurred_on date`, `note text null`, `evidence_path string(255) null` (disk privat `local`),
`recorded_by → users` (restrict), `status string(20)` (`active|voided`), `voided_by null` (`→ users`), `voided_at null`, `void_reason text null`, timestamps. Indeks (`student_id`,`academic_year_id`), (`occurred_on`, `status`). Ditulis lewat `BehaviorRecordService`.

### `point_entries` (T-902 ✅) — append-only

`student_id` (`→ students`, restrict), `academic_year_id` (`→ academic_years`, restrict), `account string(20)` (`violation|merit`), `delta int` (bertanda), `balance_after int`, `source_type`, `source_id`, `idempotency_key unique`, `created_at`.
Indeks (`student_id`,`academic_year_id`,`account`). Ditulis lewat `PointLedgerService`.

### `discipline_thresholds` (T-903 ✅)

`unit_id null` (`→ units`, restrict), `points smallint unsigned`, `action_name string(120)` (Teguran lisan, SP1, ...), `notify_guardian bool`, `is_active`, timestamps. Unik (`unit_id`,`points`). Ditulis lewat `DisciplineThresholdService`.

### `discipline_followups` (T-903 ✅)

`student_id` (`→ students`, restrict), `academic_year_id` (`→ academic_years`, restrict), `discipline_threshold_id` (`→ discipline_thresholds`, restrict), `triggered_at`, `status string(20)` (`open|done`), `done_by null` (`→ users`), `done_at null`, `note text null`, timestamps.
Unik (`student_id`,`academic_year_id`,`discipline_threshold_id`) — satu ambang hanya memicu sekali per tahun ajaran. Ditulis lewat `DisciplineFollowupService`.

### `reward_offers` (T-904 ✅)

`unit_id null` (`→ units`, restrict), `name string(150)`, `cost_points smallint unsigned`, `voucher_amount bigint unsigned`, `voucher_valid_days smallint unsigned`, `stock int unsigned null`, `is_active`, timestamps. Ditulis lewat `RewardOfferService`.

### `reward_redemptions` (T-904 ✅)

`student_id` (`→ students`, restrict), `academic_year_id` (`→ academic_years`, restrict), `reward_offer_id` (`→ reward_offers`, restrict), `cost_points` (snapshot), `voucher_amount` (snapshot), `requested_by → users` (restrict), `status string(20)` (`pending|approved|rejected|cancelled`),
`decided_by null` (`→ users`), `decided_at null`, `decision_note text null`, timestamps. Ditulis lewat `RewardRedemptionService`.

### `reward_offer_notices` (T-905 ✅)

`student_id` (`→ students`, restrict), `reward_offer_id` (`→ reward_offers`, restrict), `academic_year_id` (`→ academic_years`, restrict), `notified_at`. Unik ketiganya — notifikasi "penawaran tersedia" hanya sekali. Ditulis lewat `RewardOfferNoticeService`.

## H. Pembiasaan / mutabaah (Fase 10)

### `habit_items` (T-1001 ✅)

`unit_id null` (`→ units`, restrict), `name string(150)`, `aspect string(20)` (`spiritual|social`), `sort_order smallint unsigned`, `is_active`, `is_locked bool default false`, timestamps.
Seeder (`HabitItemSeeder`): lima item terkunci (Sholat Subuh, Dzuhur, Ashar, Maghrib, Isya; `spiritual`, `unit_id null`). Item terkunci tidak dapat dihapus, dinonaktifkan, atau diubah nama/aspeknya (Service + Policy, ADR-019). Ditulis lewat `HabitItemService`.

### `habit_logs` (T-1002 ✅)

`student_id` (`→ students`, restrict), `habit_item_id` (`→ habit_items`, restrict), `log_date date`, `done bool`, `submitted_by → users` (restrict), `submitted_at`, `verification string(20)` (`pending|verified|rejected`), `verified_by null` (`→ users`), `verified_at null`, `note text null`, timestamps.
Unik (`student_id`,`habit_item_id`,`log_date`). Indeks (`log_date`,`verification`). Ditulis lewat `HabitLogService`.

## I. Hafalan dan praktik ibadah (Fase 11)

### `surahs` (T-1101 ✅, seeder data publik `SurahSeeder`)

`number tinyint unique` (1–114), `name_latin`, `name_arabic`, `ayah_count smallint`, `juz_start tinyint`. Total 6.236 ayat.

### `memorization_materials` (T-1107 ✅, ADR-017) — master hadits & doa

`unit_id null` (`→ units`, restrict), `kind string(20)` (`hadith|prayer`), `title string(180)`, `arabic_text text null`, `translation text null`, `source string(150) null`, `sort_order smallint unsigned`, `is_active`, timestamps. Materi yang punya setoran hanya dinonaktifkan. Ditulis lewat `MemorizationMaterialService`.

### `memorization_targets` (T-1102 ✅)

`unit_id` (`→ units`, restrict), `grade string(10)`, `academic_year_id` (`→ academic_years`, restrict), `kind string(20)` (`quran|hadith|prayer`), `title string(180)`, `ranges json null` (Qur'an: daftar {surah, ayah_from, ayah_to}), `material_ids json null` (hadits/doa), `is_active`, timestamps. Ditulis lewat `MemorizationTargetService`.

### `rubrics`, `rubric_versions`, `rubric_criteria` (T-1103 ✅, port penilaian-tahfidz)

`rubric_versions.published_at` — versi terbit tidak dapat diubah. Kriteria: `name`, `mode` (`direct|deduction`), `weight`, `max_score`, `deduction_per_error`, `pass_threshold`. Ditulis lewat `RubricService`.

### `memorization_records` (T-1104 ✅)

`student_id` (`→ students`, restrict), `teacher_id → users` (restrict), `rubric_version_id` (`→ rubric_versions`, restrict), `kind string(20)` (`quran|hadith|prayer`), `type string(20) null` (`ziyadah|murajaah`, wajib hanya untuk `quran`), `memorization_material_id null` (`→ memorization_materials`, wajib untuk hadits/doa), `surah_from null`, `ayah_from null`, `surah_to null`, `ayah_to null` (wajib untuk `quran`), `scores json` (per kriteria),
`final_score decimal(5,2)`, `predicate string(2)`, `passed bool`, `note null`, `recorded_on date`, timestamps. Indeks (`student_id`,`recorded_on`). Ditulis lewat `MemorizationService`.

### `memorized_ayahs` (T-1105 ✅) — turunan untuk progres

`student_id` (`→ students`, restrict), `surah tinyint unsigned`, `ayah smallint unsigned`, `first_passed_record_id` (`→ memorization_records`, restrict). Unik (`student_id`,`surah`,`ayah`). Ditulis lewat `MemorizationService`.

### `pib_chapters`, `pib_subchapters`, `pib_materials`, `pib_scores` (T-1106 ✅, port pib-laravel)

`pib_scores`: `student_id`, `pib_material_id`, `academic_year_id`, `mistakes tinyint` (0–90), `score tinyint` (= 90 − mistakes, dihitung di Domain `PibScore`), `assessed_by`, timestamps. Unik (`student_id`,`pib_material_id`,`academic_year_id`). Ditulis lewat `PibAssessmentService`.

## J. Penilaian karakter (Fase 12, ADR-029)

### `character_profiles` (T-1201)

`unit_id → units` (unik), `curriculum string(20)` (`merdeka|k13`), `scale json` (daftar `{code, label, min}` urut menurun), `coverage_min_pct unsignedTinyInteger default 60`, `updated_by → users null`, timestamps. Ditulis lewat `CharacterSettingsService` + audit.

### `character_dimensions` (T-1201)

`unit_id → units`, `code string(30)`, `name string(100)`, `position unsignedSmallInteger`, `is_active bool`, `description_templates json` (kalimat per kode skala), timestamps. Unik (`unit_id`,`code`). Dimensi yang sudah dipakai hasil penilaian tidak dihapus, hanya dinonaktifkan.

### `character_components` (T-1201)

`character_dimension_id → character_dimensions` (cascade), `source string(30)` (`habits_aspect|habits_items|attendance_on_time|violation_points|merit_points|memorization|teacher_observation`), `weight unsignedTinyInteger` (jumlah per dimensi = 100, divalidasi service), `params json` (aspek, id item, tingkatan poin), timestamps.

### `character_reviews` (T-1202)

`classroom_id → classrooms`, `academic_year_id → academic_years`, `status string` (`draft|submitted|approved`), `computed_at null`, `submitted_by/at null`, `approved_by/at null`, `reopened_by/at null`, `reopen_reason text null`, timestamps. Unik (`classroom_id`,`academic_year_id`).

### `character_assessments` (T-1202)

`character_review_id → character_reviews` (cascade), `student_id → students`, `character_dimension_id → character_dimensions` (restrict), `computed_score decimal(5,2) null` (null = data kurang), `computed_level string(10) null`, `final_level string(10) null`, `override_reason text null`, `overridden_by → users null`, `description text null`, `inputs json` (angka sumber, cakupan, salinan konfigurasi), timestamps. Unik (`character_review_id`,`student_id`,`character_dimension_id`).

## K. Ujian CBT (Fase 15, ADR-020)

### `subjects` (T-1501 ✅)

`unit_id → units` (restrict), `code string(20)` (huruf besar), `name string(100)`, `is_active bool default true`, timestamps. Unik (`unit_id`,`code`), indeks (`unit_id`,`is_active`). Ditulis lewat `SubjectService`.

### `teaching_assignments` (T-1501 ✅)

`user_id → users` (guru aktif, restrict), `subject_id → subjects` (restrict), `classroom_id → classrooms` (restrict), `academic_year_id → academic_years` (restrict), timestamps. Unik (`user_id`,`subject_id`,`classroom_id`,`academic_year_id`), indeks (`academic_year_id`,`classroom_id`). Ditulis lewat `TeachingAssignmentService`.

### `student_exam_pins` (T-1502 ✅)

`student_id → students` unik (restrict), `pin_hash`, `reset_by → users` (restrict), `reset_at`, timestamps. PIN 6 digit di-hash dan tidak pernah ditampilkan ulang setelah dibuat; ditulis hanya lewat `StudentExamPinService`.

### `exams` (T-1503 ✅)

`report_term` opsional menyimpan pilihan komponen ujian rapor (`mid` untuk STS atau `final` untuk SAS/SAT). Nilai kosong mempertahankan perilaku ujian biasa.

`remedial_participants.mastery_override` bernilai nullable boolean. Nilai true berarti guru mencentang Tuntaskan siswa. Nilai null atau false lama mengikuti perbandingan nilai efektif dengan KKTP. Checkbox yang dilepas disimpan sebagai null. Perubahan dicatat dalam audit.

`exam_period_id null` (opsional, belum ber-FK sampai Rilis peralihan), `subject_id → subjects` (restrict), `title string(150)`, `grade string(10) null`, `classroom_ids json`, `opens_at`, `closes_at`, `duration_minutes`, `shuffle_questions bool`, `shuffle_options bool`, `weights json` (default `{mcq:2, matching:2, essay_paper:4}`), `access_token string(20) null`, `violation_limit tinyint default 3`, `device_modes json` (`lab|tablet|phone`), `show_result_to_guardian bool default false`, `status string(32)` (`draft|scheduled|running|finished`), `locked_at null`, `created_by → users` (restrict), timestamps. Ditulis lewat `ExamService`.

### `exam_questions`, `exam_question_options` (T-1504 ✅)

`exam_questions`: `exam_id → exams` (restrict), `type string(20)` (`mcq|matching|essay_paper`), `body text`, `is_rtl bool`, `image_path null` (disk privat `local` `cbt/questions/`), `sort_order`, `answer_key json null` (disembunyikan dari `StudentExamQuestionResource`). `exam_question_options`: `exam_question_id → exam_questions` (cascade), `label string(20)`, `body text`, `sort_order`. Ditulis lewat `ExamQuestionService`.

### `exam_sessions` (T-1505 ✅)

`exam_id → exams` (restrict), `student_id → students` (restrict), `started_at`, `deadline_at`, `extra_minutes smallint default 0`, `status string(32)` (`in_progress|locked|submitted|auto_closed|force_closed`), `device_type string(20)` (`lab|tablet|phone`), `device_token string(64)`, `shuffle_seed int`, `last_seen_at`, `takeover_count`, timestamps. Unik (`exam_id`,`student_id`), indeks (`exam_id`,`status`). Ditulis lewat `ExamSessionService`.

### `exam_answers` (T-1505 ✅)

`exam_session_id → exam_sessions` (cascade), `exam_question_id → exam_questions` (restrict), `answer json null`, `is_flagged bool`, `client_ts timestamp`, `received_at timestamp`, timestamps. Unik (`exam_session_id`,`exam_question_id`); upsert idempoten.

### `exam_violations` (T-1508 ✅) — append-only

`exam_session_id → exam_sessions` (cascade), `kind string(32)` (`tab_hidden|fullscreen_exit|copy_paste|takeover`), `occurred_at timestamp`, `counted bool` (false untuk mode `phone` dan `takeover`). Indeks (`exam_session_id`,`counted`). Ditulis lewat `ExamViolationService`.

### `exam_essay_scores` (T-1507 ✅)

`exam_session_id → exam_sessions` (cascade), `exam_question_id → exam_questions` (restrict), `score unsignedTinyInteger`, `scored_by → users` (restrict), timestamps. Unik (`exam_session_id`,`exam_question_id`). Ditulis lewat `ExamEssayScoreService`.

### `exam_results` (T-1506 ✅)

`exam_session_id → exam_sessions` unik (cascade), `auto_points unsignedInteger`, `essay_points unsignedInteger null`, `max_points unsignedInteger`, `score unsignedTinyInteger null`, `status string(20)` (`awaiting_essay|final`), `computed_at timestamp`, timestamps. Dihitung oleh `ExamScorer` dan ditulis lewat `ExamScoringService`.

## L. Modul kerangka (ADR-022) — field minimal, isi menyusul

### `feature_flags` (T-211 ✅)

`key string(50) unique`, `enabled bool`, `updated_by → users null` (null on delete), timestamps. Kunci yang diizinkan = enum `App\Enums\Feature`: `attendance`, `behavior`, `rewards`, `habits`, `quran`, `attitude`, `cbt`, `staff_attendance`, `lesson_schedule`, `assignments`, `report_cards`, `cash_book`, `dormitory`, `billing`, `midtrans`, `wallet`, `exam_eligibility`.
Tanpa baris → bawaan dari enum: `dormitory` (T-1606) **nonaktif**, lainnya termasuk `billing`, `midtrans`, `wallet`, `exam_eligibility` **aktif** (ADR-049, memperbarui ADR-021); baris hanya ditulis untuk modul yang diubah admin. Dibaca/ditulis hanya lewat `App\Services\Features\FeatureFlags` (`enabled()`, cache `feature_flags.values` dibuang setelah commit, perubahan diaudit `feature_flags_updated` berisi modul yang berubah); menu dan middleware `feature:<key>` memakai nilai ini.

### `student_cards` — perluasan RFID (T-501, ADR-022)

Tambah `kind string` (`qr|rfid`). Untuk `rfid`, `token_hash` = SHA-256 dari UID yang dinormalisasi (huruf besar, tanpa pemisah). Pembaca RFID USB bekerja seperti keyboard sehingga memakai input gerbang yang sama.

### `staff_cards` (T-2438, ADR-071)

`user_id → users` (cascade), `token_hash string(64)` (indeks biasa), kolom virtual `active_token_hash = CASE WHEN revoked_at IS NULL THEN token_hash ELSE NULL END` unik (`staff_cards_active_token_hash_unique`), `issued_at`, `revoked_at null`, `issued_by → users null`, timestamps. Indeks (`user_id`,`revoked_at`). Kartu RFID pegawai terpisah dari `student_cards`; UID aktif dicek silang di kedua tabel.

### `staff_attendances`, `staff_leave_requests` (T-1601, T-2438)

`staff_attendances`: `user_id`, `work_date date`, `check_in_at null`, `check_out_at null`, `status` (`present|late|leave|sick|absent`), `source` (`gate|manual`), `note null`, `verified_at null`, `verified_by → users null`. Unik (`user_id`,`work_date`). Indeks (`work_date`,`status`), (`verified_at`). Hanya baris dengan `verified_at IS NOT NULL` yang dihitung oleh `AttendanceDeductionCalculator`.
`staff_leave_requests`: `user_id`, `type` (`leave|sick|duty`), `starts_on`, `ends_on`, `reason`, `status` (`pending|approved|rejected`), `decided_by null`, `decided_at null`.

### `lesson_periods`, `lesson_schedules` (T-1602)

`lesson_periods`: `unit_id`, `sort_order`, `starts_at time`, `ends_at time`. `lesson_schedules`: `classroom_id`, `academic_year_id`, `weekday tinyint` (1–7), `lesson_period_id`, `subject_id`, `teacher_id → users`. Unik (`classroom_id`,`weekday`,`lesson_period_id`).

### `assignments` (T-1603)

`subject_id`, `classroom_id`, `teacher_id → users`, `title`, `description text null`, `due_at`, `attachment_path null`. Tanpa pengumpulan jawaban di kerangka.

### `report_cards` (T-1604)

`student_id`, `academic_year_id`, `semester` (`odd|even`), `file_path` (PDF, disk privat), `published_at null`, `uploaded_by → users`. Unik (`student_id`,`academic_year_id`,`semester`).

### `cash_categories`, `cash_entries` (T-1605) — append-only

`cash_categories`: `unit_id null`, `code`, `name`, `direction` (`in|out`), `is_active`. `cash_entries`: `unit_id`, `entry_date`, `cash_category_id`, `amount bigint` (positif), `description`, `reference null`, `recorded_by`, `reverses_entry_id null` (koreksi = entri pembalik).

### `dorm_rooms`, `dorm_placements` (T-1606)

`dorm_rooms`: `unit_id null`, `name`, `gender` (`male|female`), `capacity smallint`, `is_active`. `dorm_placements`: `student_id`, `dorm_room_id`, `starts_on`, `ends_on null`. Satu penempatan aktif per siswa.

## M. E-Rapor format RDM (ADR-043, T-1801)

`term` di semua tabel = `ReportTerm` (`mid` = STS, `final` = SAS/SAT). Semester = baris `academic_years` milik rombel penugasan. Ditulis lewat service `App\Services\ReportGrades\*` dengan `AuditLogger`.

### `grading_configs`

`teaching_assignment_id` unik (cascade), `kktp tinyint` (70), bobot `mid_weight_summative` (50), `mid_weight_test` (50), `final_weight_summative` (50), `final_weight_mid_test` (0), `final_weight_final_test` (50). Baris tidak ada = bawaan `GradingConfig::DEFAULTS`.

### `assessment_scopes`, `summative_scores`

`assessment_scopes`: `teaching_assignment_id` (restrict), `sequence` (unik per penugasan; = sheet `SUM n` di RDM), `learning_objective_id null` (TP asal), `summary string(500)`, `kktp tinyint`, `include_in_mid bool` (dihitung di rapor STS). `summative_scores`: `assessment_scope_id` (cascade), `student_id`, `score decimal(5,2) null` (kosong ≠ 0). Unik (`assessment_scope_id`,`student_id`).

### `test_scores`

`teaching_assignment_id`, `student_id`, `term`, `score decimal(5,2) null`. Unik (`teaching_assignment_id`,`student_id`,`term`).

### `grade_submissions`, `competency_overrides`

`grade_submissions`: `teaching_assignment_id`, `term`, `submitted_by → users`, `submitted_at`; unik (`teaching_assignment_id`,`term`); dibuka kembali = baris dihapus + audit. `competency_overrides`: `teaching_assignment_id`, `student_id`, `term`, `description string(300)`, `updated_by null`; unik per tiga kolom pertama.

### `report_homeroom_records`, `report_locks`, `report_print_settings`

`report_homeroom_records`: `classroom_id`, `student_id`, `term`, `sick`/`permit`/`absent smallint`, `note text null`, `updated_by null`; unik (`classroom_id`,`student_id`,`term`). `report_locks`: `classroom_id`, `term`, `locked_by`, `locked_at`; unik (`classroom_id`,`term`). `report_print_settings`: `unit_id`, `academic_year_id`, `term`, `title`, `place null`, `printed_on date null`, `paper` (`a4|f4`), `show_parent_response bool`; unik per tiga kolom pertama.

### Tambahan `subjects`

`report_group string(100) null` (induk mapel di rapor, mis. Pendidikan Agama Islam) dan `report_position smallint` (urutan cetak).

## N. PPDB & Portal Pendaftar (ADR-039..041, ADR-045, ADR-047, ADR-052)

Fondasi ADR-053 / T-2301: `ppdb_waves.flow string(20)` (`legacy|staged`, enum `PpdbFlow`, bawaan `legacy` untuk mempertahankan gelombang lama), `selection_booking_deadline datetime null` dalam WITA. `ppdb_selection_sessions`: `id`, `ppdb_wave_id` (FK restrict delete), `starts_at datetime`, `ends_at datetime`, `is_active bool` (true), timestamps; indeks (`ppdb_wave_id`, `starts_at`). Sesi harus tetap milik gelombang asal; waktu akhir sesudah awal divalidasi service. T-2302 menambahkan `capacity unsigned integer null` (belum diatur = tidak dapat dipesan, tanpa kuota bawaan). `ppdb_applicants` mendapat `selection_session_id` FK nullable restrict delete, `selection_booked_at datetime null`, `selection_attendance string(20)` (`scheduled|present|absent`, enum `SelectionAttendance`, bawaan `scheduled`), `selection_attended_at datetime null`, `disqualified_at datetime null`, `disqualification_reason string(255) null`. Indeks `ppdb_unbooked_index` pada (`ppdb_wave_id`, `disqualified_at`, `selection_session_id`). Waktu WITA; gugur terpisah dari `decision` dan tidak mengubah catatan pembayaran. Migrasi baru `2026_12_04_100002_add_ppdb_session_bookings`; gelombang lama tetap `legacy`.

- `ppdb_waves`: `unit_id`, `academic_year_id`, `name`, `quota`, `form_fee`, `requirements text null`, `opens_on date null`, `closes_on date null`, `verification_deadline date null`, `test_schedule string(255) null`, `announcement_on date null`, `contact string(150) null`, `announced_at datetime null`, `show_scores bool (false)`, `reregistration_deadline date null`, `is_active bool`. Unik (`unit_id`, `academic_year_id`, `name`).
- `ppdb_applicants`: `unit_id`, `ppdb_wave_id`, `registration_number` unik, data biodata & orang tua/wali, `photo_path null`, `status` (`registered|paid|converted`), `source` (`office|online`), `fee_amount`, `fee_paid_at null`, `fee_received_by null`, `academic_score`, `interview_score`, `decision` (`pending|passed|failed`), `decision_note null`, `student_id null`, `user_id null` unik (`nullOnDelete`), `converted_at null`, `reregistered_at null`, `created_by null`.
- `ppdb_applicant_documents`: `ppdb_applicant_id` (cascade), `requirement string(100) null`, `original_name`, `path` (disk `local`), `mime_type`, `size`, `status` (`pending|accepted|revision`, bawaan `pending`), `review_note text null`, `reviewed_by null`, `reviewed_at datetime null`.
- `ppdb_announcements`: `ppdb_wave_id` (cascade), `title string(150)`, `body text`, `published_at datetime`, `created_by null`. Indeks (`ppdb_wave_id`, `published_at`).
- T-2303: `ppdb_waves.entrance_fee unsigned bigint null` (rupiah, diatur service sebelum pengumuman); `entrance_fee_due_at datetime null` dibekukan satu bulan kalender WITA sejak pengumuman pertama (`addMonthNoOverflow`, tanggal/jam sama). Gelombang `legacy` tidak mendapat tagihan baru.
- P-29 / ADR-054 menambahkan `entrance_fee_male` dan `entrance_fee_female`, keduanya unsigned bigint nullable. Tarif khusus dipilih berdasarkan gender pendaftar sebelum tagihan diterbitkan, dengan fallback ke entrance_fee. Unit berasal dari gelombang. Migrasi `2026_12_04_220001_add_gender_entrance_fees_to_ppdb_waves` diterapkan setelah backup. Gelombang baru melalui PpdbService memakai flow staged.
- T-2404 menambahkan `min_age_months` dan `max_age_months` (unsigned smallint nullable) pada `ppdb_waves`: batas usia calon siswa dalam bulan per `academic_years.starts_on` gelombang, diisi bebas oleh panitia (kosong = tanpa batas). Migrasi `2026_12_05_100001_add_age_limits_to_ppdb_waves`.
- `ppdb_entrance_bills`: `id`, `ppdb_applicant_id` FK unik restrict delete, `amount unsigned bigint`, `issued_at datetime`, `due_at datetime`, `paid_at datetime null`, `cash_entry_id` FK unik null (`restrictOnDelete`), `payment_order_id` FK unik null (`restrictOnDelete`), `paid_by` FK null (`nullOnDelete`), `late_approved_at datetime null`, `late_approved_by` FK null (`nullOnDelete`), `late_approval_reason text null`, timestamps; indeks (`paid_at`, `due_at`). Satu tagihan per pendaftaran; tanpa `student_id` atau invoice siswa. Nominal/tenggat tersalin saat penerbitan; pengumuman ulang tidak mengubahnya. Terlambat adalah turunan `paid_at IS NULL` dan waktu sekarang > `due_at`. `payment_orders` menambah `ppdb_entrance_bill_id` FK null (`restrictOnDelete`). Migrasi `2026_12_04_100003_create_ppdb_entrance_bills` & `2026_12_04_100004_add_ppdb_entrance_payments`.
- T-2413 / ADR-057: `ppdb_waves.spp_fee_type_id` FK nullable ke `fee_types`. `ppdb_entrance_bills` menyimpan rincian beku `entrance_amount`, `spp_fee_type_id`, `spp_amount`, dan `spp_period`. `amount` tetap total untuk pelunasan. Tagihan lama dengan `entrance_amount` kosong memakai `amount` sebagai nominal uang pangkal. SPP yang sudah lunas dicatat pada `invoices` saat konversi, dengan periode hari pertama bulan tahun ajaran. Migrasi `2026_12_05_110001_add_first_month_spp_to_ppdb`.
- ADR-059: `ppdb_waves.entrance_components json null` (`{L: [{name, amount}], P: [...]}`) dan `ppdb_waves.spp_amount unsigned bigint null` (kosong = tarif jenis SPP); `ppdb_entrance_bills.entrance_lines json null` (rincian beku; kosong untuk tagihan lama). Migrasi `2026_12_05_130001_add_entrance_components_to_ppdb`.
- T-2431 / ADR-067: `ppdb_entrance_bills` menambah `voided_at datetime null`, `voided_by` FK null (`nullOnDelete`), `void_reason text null`, serta kolom generated virtual `active_applicant_id` (`CASE WHEN voided_at IS NULL THEN ppdb_applicant_id ELSE NULL END`, nullable, unik `ppdb_entrance_bills_active_applicant_unique`) untuk menjamin maksimal satu tagihan aktif per pendaftar di tingkat DB; indeks unik tunggal `ppdb_applicant_id` diganti indeks biasa + indeks (`ppdb_applicant_id`, `voided_at`). Migrasi `2026_12_07_000001_add_void_columns_to_ppdb_entrance_bills`.
- T-2433 / ADR-067: `ppdb_applicants` menambah `SoftDeletes` (`deleted_at` timestamp nullable, indeks `ppdb_applicants_deleted_at_idx`), `deleted_by` FK null ke `users` (`nullOnDelete`), dan `delete_reason text null`; nomor pendaftaran tetap unik global termasuk arsip (tidak dipakai ulang), sedangkan `user_id` dilepas dari pendaftar saat arsip agar akun login yatim dapat dinonaktifkan (`is_active=false`) dan dilepas `username`/`phone`/`email`-nya. Migrasi `2026_12_07_000002_add_soft_deletes_to_ppdb_applicants`.
- T-2415 / ADR-060: `ppdb_applicants.result_announced_at` timestamp nullable (pengumuman hasil per pendaftar, alur bertahap). Migrasi `2026_12_05_150001_add_result_announced_at_to_ppdb_applicants`.
- T-2414 / ADR-057: `ppdb_waves.reregistration_final_on` bertipe date nullable (batas akhir WITA). Gugur daftar ulang memakai `ppdb_applicants.disqualified_at` dan `disqualification_reason`. Tinjauan pengembalian memakai dua nilai baru pada `payment_orders.review_reason`. Migrasi `2026_12_05_110002_add_reregistration_final_on_to_ppdb_waves`.
- T-2305: `ppdb_wave_requirements` (`ppdb_wave_id`, `version`, `key`, `label`, `type` `text|file`, `is_required`, `position`, `help_text`; unik `ppdb_wave_id, version, key`), `ppdb_applicant_answers` (`ppdb_applicant_id`, `requirement_key`, `requirement_version`, `value`, `updated_by`; unik `ppdb_applicant_id, requirement_key`), `ppdb_waves.requirement_version` (bawaan 1), `ppdb_applicants.requirement_version` (nullable), dan `ppdb_applicant_documents.requirement_key` (nullable; berkas lama tetap utuh). Migrasi `2026_12_04_100005_create_ppdb_requirements_tables`.

### Arsip prestasi & konseling (ADR-062)

`student_achievements` dan `counseling_sessions` mendapat `archived_at timestamp null` (indeks; kolom soft delete, `DELETED_AT`), `archived_by null` (`→ users`, null on delete), `archive_reason string(500) null`. Baris yang diarsipkan tersembunyi dari kueri biasa; dibuka lewat saringan Arsip (`onlyTrashed`).
