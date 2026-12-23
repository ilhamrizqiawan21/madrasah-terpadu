# PAYMENTS — Integrasi Midtrans

Baca seluruh dokumen ini sebelum menyentuh Fase 7. Uang orang tua dipertaruhkan: **tidak ada improvisasi**.
Referensi resmi: https://docs.midtrans.com (Snap, HTTP Notification, Get Status API). Bila dokumen resmi berbeda dengan dokumen ini, berhenti dan laporkan (AI_RULES §9).

## 1. Prinsip

1. Midtrans hanya untuk **uang masuk**: pelunasan tagihan (`purpose=invoices`), isi saldo kantin (`purpose=wallet_topup`), biaya formulir PPDB (`purpose=ppdb_fee`, ADR-041), dan uang pangkal PPDB (`purpose=ppdb_entrance_fee`, ADR-053 / T-2304).
2. **Satu-satunya** pemicu status lunas/saldo bertambah adalah notifikasi webhook yang (a) lolos `MidtransSignature` **atau** (ADR-046) tiba untuk order yang ada dan masih `pending`, lalu (b) dikonfirmasi Get Status API, dan (c) nominalnya cocok dengan database. Isi webhook tidak pernah dipercaya.
3. Callback JavaScript Snap (`onSuccess`, `onPending`, `onError`, `onClose`) hanya untuk navigasi UI.
4. `gross_amount` selalu dihitung server dari database. Browser hanya mengirim **id tagihan**, **nominal top-up** yang divalidasi rentangnya, atau pendaftar PPDB terverifikasi (`ppdb_waves.form_fee`).

| `purpose`           | Awalan `order_id` | Pemilik order        | Sumber `gross_amount`            |
| ------------------- | ----------------- | -------------------- | -------------------------------- |
| `invoices`          | `INV-` + ULID     | `student`+`guardian` | Sisa tagihan di `invoices`       |
| `wallet_topup`      | `TOP-` + ULID     | `student`+`guardian` | Input tervalidasi rentang top-up |
| `ppdb_fee`          | `PPD-` + ULID     | `ppdb_applicant`     | `ppdb_waves.form_fee`            |
| `ppdb_entrance_fee` | `PPE-` + ULID     | `ppdb_entrance_bill` | `ppdb_entrance_bills.amount`     |

5. Pemrosesan idempoten: notifikasi yang sama boleh datang berkali-kali dan urutannya tidak dijamin.
6. Server Key dan Signature Secret Key hanya di `.env` dan `config('services.midtrans.*')`. Client Key boleh ke frontend.

## 2. Konfigurasi

`.env`: `MIDTRANS_IS_PRODUCTION`, `MIDTRANS_SERVER_KEY`, `MIDTRANS_SIGNATURE_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_MERCHANT_ID` (sudah ada di `.env.example`, dibaca di `config/services.php` ✅).

|                   | Sandbox                                                 | Production                                      |
| ----------------- | ------------------------------------------------------- | ----------------------------------------------- |
| Snap API          | `https://app.sandbox.midtrans.com/snap/v1/transactions` | `https://app.midtrans.com/snap/v1/transactions` |
| Snap JS           | `https://app.sandbox.midtrans.com/snap/snap.js`         | `https://app.midtrans.com/snap/snap.js`         |
| Core API (status) | `https://api.sandbox.midtrans.com/v2/{order_id}/status` | `https://api.midtrans.com/v2/{order_id}/status` |
| Auth              | HTTP Basic, username = Server Key, password kosong      | sama                                            |

**Kunci tanda tangan (2026-12-23).** Sejak 28 Oktober 2026 `signature_key` = SHA512(order_id + status_code + gross_amount + **Signature Secret Key**), bukan lagi Server Key ([Access Keys](https://docs.midtrans.com/docs/access-keys)). Server Key tetap untuk memanggil API. `MIDTRANS_SIGNATURE_KEY` kosong → memakai Server Key, yang hanya benar bila akun belum pernah mengganti salah satu kunci.

**Kerahasiaan lokasi kunci (arahan pemilik 2026-11-29).** Kunci Midtrans hanya diisi pengelola server di `.env`. Antarmuka web (termasuk Pengaturan > Payment Gateway) **tidak boleh** menyebut lokasi penyimpanan kunci, nama variabel `MIDTRANS_*`, atau potongan kunci; cukup status "Terpasang/Belum dipasang", kecocokan mode, dan hasil Tes koneksi (`GatewayHealthService`). Pesan berbahasa teknis (nama variabel) hanya di CLI `payments:check-config`.

URL notifikasi diisi di dashboard Midtrans: `https://<domain>/webhooks/midtrans`. Snap JS dimuat dengan atribut `data-client-key`, hanya di halaman pembayaran, dan domainnya diizinkan di CSP.

Pengecekan siap produksi (T-1404): `MIDTRANS_IS_PRODUCTION=true` **dan** Server Key berawalan `Mid-server-` (bukan `SB-Mid-server-`). Perintah `php artisan payments:check-config` menolak kombinasi yang tidak konsisten. (Aplikasi lama tertangkap memakai sandbox di produksi; ini tidak boleh terulang.)

### 2a. Satu akun Midtrans untuk dua aplikasi (masa peralihan)

Aplikasi lama sekolah sudah memakai akun Midtrans yang sama. Dasbor Midtrans hanya punya satu URL notifikasi, jadi **jangan mengubah URL notifikasi di dasbor** selama aplikasi lama masih menerima pembayaran.

- Setiap permintaan Snap dari aplikasi ini mengirim header **`X-Override-Notification: https://<domain>/webhooks/midtrans`** sehingga notifikasi order kita dikirim ke aplikasi ini saja, dan pengaturan dasbor (milik aplikasi lama) tidak tersentuh. Header ini terdokumentasi untuk Core API; untuk Snap, **verifikasi di sandbox** pada T-701/T-708 bahwa notifikasi benar datang ke URL override. Bila tidak berlaku untuk Snap, berhenti dan laporkan ke arsitek (alternatif: `X-Append-Notification` + aplikasi lama mengabaikan order berawalan kita).
- `order_id` aplikasi ini selalu berawalan `INV-` / `TOP-` / `PPD-` + ULID, sehingga tidak bentrok dengan order aplikasi lama. Webhook yang `order_id`-nya tidak dikenal dicatat di `payment_notifications` lalu diabaikan dengan respons 200 (bukan galat), supaya Midtrans tidak mengulang terus.
- Sebelum memakai kunci produksi, pastikan akun benar-benar produksi: Server Key berawalan `Mid-server-` dan halaman bayar aplikasi lama beralamat `app.midtrans.com` (bukan `app.sandbox.midtrans.com`).

## 3. Membuat order (Snap)

`PaymentOrderService::createForInvoices(Guardian, Student, invoiceIds)` / `createForTopUp(Guardian, Student, amount)`:

1. Otorisasi: wali terhubung ke siswa. Tagihan milik siswa itu, status `unpaid` (tagihan `partial` dibayar di kasir), belum ada di order `pending` lain yang belum kedaluwarsa.
2. Hitung `gross_amount` = jumlah sisa tagihan. Top-up: `min_top_up ≤ amount ≤ max_top_up` (`config/sekolah.php`).
3. Dalam transaksi: buat `payment_orders` (`order_id` = `INV-` / `TOP-` + ULID, `expires_at` = sekarang + `order_expiry_hours`) + `payment_order_items`.
4. Setelah commit: `MidtransClient::createSnapTransaction()` dengan body:
    ```json
    {
        "transaction_details": {
            "order_id": "INV-01J...",
            "gross_amount": 150000
        },
        "item_details": [
            {
                "id": "invoice-812",
                "price": 150000,
                "quantity": 1,
                "name": "SPP MI November 2026"
            }
        ],
        "customer_details": {
            "first_name": "<nama siswa>",
            "last_name": "(<NIS>)",
            "phone": "<no HP wali>"
        },
        "enabled_payments": [
            "other_qris",
            "gopay",
            "shopeepay",
            "bca_va",
            "bni_va",
            "bri_va",
            "permata_va",
            "echannel"
        ],
        "expiry": { "unit": "hours", "duration": 24 },
        "callbacks": {
            "finish": "https://<domain>/wali/pembayaran/INV-01J.../selesai"
        }
    }
    ```
    Jumlah `item_details.price × quantity` **harus sama** dengan `gross_amount`. `name` maks 50 karakter.
5. Simpan `snap_token` + `redirect_url`. Gagal memanggil Midtrans → order `failed`, tampilkan galat dan izinkan coba lagi.

## 4. Webhook

`POST /webhooks/midtrans` (`MidtransWebhookController`, tanpa CSRF, `throttle:120,1`):

1. Simpan baris `payment_notifications` (payload mentah, `signature_valid`).
2. Signature tidak valid → log peringatan (tanpa payload lengkap). **ADR-046:** bila order ada dan `pending`, dan belum dicek dalam 30 detik terakhir (`Cache::add midtrans-unsigned:<order_id>`), job konfirmasi tetap dijalankan dan respons **200** `{"status":"confirming"}`; selain itu respons **403** dan berhenti.
3. Valid → dispatch `ProcessMidtransNotification(order_id)` ke antrean `payments` → respons **200** `{"status":"ok"}`.

`ProcessMidtransNotification` (`MidtransNotificationProcessor`):

1. `DB::transaction`: ambil order dengan `lockForUpdate()`. Tidak ada order → tandai notifikasi `unknown_order`, selesai.
2. Panggil Get Status API untuk `order_id` (jangan percaya isi webhook saja).
3. Bandingkan `gross_amount` (string Midtrans "150000.00" → integer 150000) dengan order (`MidtransStatusMapper::paidAmountMatches`). Bila dasbor Midtrans membebankan biaya transaksi ke pembayar, `gross_amount` = nominal order + biaya; nominal dianggap cocok hanya bila `metadata.extra_info.gross_amount_info.original_amount` = nominal order dan `gross_amount` = `original_amount` + `customer_imposed_payment_fee` (> 0). Tagihan/saldo tetap dicatat sebesar nominal order. Selain itu → `process_result=amount_mismatch`, **jangan** tandai lunas, kirim peringatan ke bendahara. Order yang pernah ditahan `amount_mismatch` lalu terbukti cocok saat dicek ulang otomatis ditandai sudah ditinjau (2026-12-08, keluhan hari pertama: QRIS/VA dengan biaya pembayar).
4. Petakan status lewat `MidtransStatusMapper` (Domain, unit test penuh):

| `transaction_status`                     | `fraud_status` | Status order                                                        |
| ---------------------------------------- | -------------- | ------------------------------------------------------------------- |
| `settlement`                             | —              | `paid`                                                              |
| `capture`                                | `accept`       | `paid`                                                              |
| `capture`                                | `challenge`    | tetap `pending` (bendahara memeriksa di dashboard)                  |
| `pending`                                | —              | `pending`                                                           |
| `expire`                                 | —              | `expired`                                                           |
| `cancel`, `deny`                         | —              | `failed`                                                            |
| `refund`, `partial_refund`, `chargeback` | —              | **tidak diotomatisasi**: tandai `needs_review`, beri tahu bendahara |

5. Transisi ke `paid` hanya dari `pending`/`expired` (pembayaran yang tiba setelah order kedaluwarsa tetap sah). Order sudah `paid` → `process_result=duplicate`, selesai.
6. Saat `paid`:
    - `invoices`: buat `payments` (`method=midtrans`, `payment_order_id`, nomor kuitansi) + `payment_allocations` per item; perbarui `invoices.paid_total` dan status. Tagihan yang sudah lunas lewat kasir di sela waktu itu → order ditandai kelebihan bayar, bendahara diberi tahu dan mengembalikan manual (U-05, 2026-11-28). Bila `PAYMENTS_OVERPAYMENT_TO_WALLET=true`, kelebihan dicatat sebagai **saldo kantin** siswa dengan entri `adjustment` (ADR-009).
    - `wallet_topup`: `WalletService::topUp()` dengan `idempotency_key = midtrans:<order_id>`.
    - `AuditLogger`, lalu notifikasi `InvoicePaid` / `WalletToppedUp` ke semua wali (afterCommit).
7. Simpan `last_status_payload`, `payment_type`, `midtrans_transaction_id`, `paid_at`; tandai `payment_notifications.processed_at`.

## 5. Kedaluwarsa dan rekonsiliasi

- `ExpirePaymentOrders` (setiap 15 menit): order `pending` dengan `expires_at` < sekarang − 15 menit → cek Get Status → petakan (bisa saja ternyata sudah lunas).
- `payments:reconcile {date?}` (harian 01.00 WITA): semua order yang dibuat kemarin dibandingkan dengan Get Status. Selisih ditulis ke log dan dikirim sebagai notifikasi ke bendahara. Tidak ada koreksi otomatis selain yang diizinkan oleh tabel status di §4.

## 6. Skenario uji wajib (Http::fake, tanpa jaringan)

1. Webhook `settlement` valid → tagihan lunas, kuitansi dibuat, wali dapat notifikasi.
2. Webhook yang sama dikirim 2x berturut-turut → hanya satu pembayaran.
3. Dua webhook diproses bersamaan (tes MariaDB) → hanya satu pembayaran.
4. Signature salah: order tak dikenal/bukan pending/dalam jeda 30 detik → 403, tanpa panggilan Midtrans; order pending → tetap dikonfirmasi Get Status (lunas hanya bila Midtrans menyatakan lunas).
5. Signature benar tetapi Get Status mengembalikan `pending` → tidak lunas.
6. Nominal berbeda → `amount_mismatch`, tidak lunas, bendahara diberi tahu. Nominal + biaya yang dibebankan ke pembayar (`gross_amount_info`) → lunas sebesar nominal order.
7. `expire` → order `expired`, tagihan dapat dibayar lagi.
8. `settlement` datang setelah `expire` → lunas.
9. Order tidak dikenal → dicatat, 200, tidak ada perubahan.
10. Tagihan sudah dilunasi kasir sebelum webhook → order ditandai kelebihan bayar + notifikasi bendahara (saldo kantin hanya bila flag dinyalakan).
11. Top-up `settlement` → saldo bertambah sekali.
12. Browser mengirim `gross_amount` palsu ke endpoint pembuatan order → diabaikan (nominal dari DB).
13. Wali mencoba membayar tagihan anak lain → 404.
14. `capture` + `challenge` → tetap pending.

## 7. Uji manual di sandbox (T-708)

Pakai simulator pembayaran sandbox Midtrans untuk QRIS/GoPay/VA. Untuk webhook di lokal, gunakan tunnel (mis. `cloudflared tunnel --url http://localhost:8000`) dan isi URL notifikasi sandbox ke URL tunnel. Catat hasil setiap skenario §6 di bukti tugas.

## 8. Peralihan dari aplikasi lama

- **Tanggal peralihan** ditetapkan klien. Mulai tanggal itu, tagihan baru **hanya** terbit di aplikasi ini; aplikasi lama hanya untuk melihat riwayat.
- Tunggakan aplikasi lama per tanggal peralihan diimpor sebagai **saldo awal** (T-610) dan diperiksa bersama bendahara (T-1411).
- Setelah aplikasi lama berhenti menerima pembayaran, URL notifikasi di dasbor boleh diarahkan ke aplikasi ini; header override tetap dikirim.

## 9. Catatan implementasi (2026-11-28, T-701–T-707)

- Kode: `MidtransClient` (HTTP, retry 5xx 2x, timeout 10 dtk), `PaymentOrderService` (§3), `MidtransWebhookController` + job `ProcessMidtransNotification` (antrean `payments`) + `MidtransNotificationProcessor` (§4), `MidtransStatusMapper` (Domain), `ExpirePaymentOrders` + `PaymentReconciliationService`/`payments:reconcile` (§5), `payments:check-config` (§2).
- Get Status menjawab `status_code` 201/202/407 di body untuk pending/deny/expire; klien memperlakukan body yang memuat `transaction_status` sebagai status sah. Body tanpa `transaction_status` dengan `status_code` 404 = order belum punya transaksi (wali tidak memilih metode) → `ExpirePaymentOrders` menandai `expired` setelah lewat batas.
- "Tandai `needs_review`" (§4 tabel) disimpan sebagai `payment_orders.review_reason` (`amount_mismatch|needs_review|overpaid|challenge`) tanpa mengubah status order; bendahara menutupnya lewat "Tandai sudah ditinjau" di Keuangan > Pembayaran online.
- Kelebihan bayar (§4 langkah 6, ADR-009): **bawaan dimatikan (U-05, 2026-11-28)** — order ditandai `review_reason=overpaid`, bendahara diberi tahu dan mengembalikan manual. `PAYMENTS_OVERPAYMENT_TO_WALLET=true` mengaktifkan entri `adjustment` dompet berkunci `midtrans-overpaid:<order_id>`.
- Tagihan `partial` tetap tidak bisa dibayar online (U-14 diputuskan: ikuti §3).
- `payment_notifications` append-only; satu-satunya perubahan adalah pengisian `processed_at` + `process_result` sekali oleh pemroses.

## 10. Fondasi tagihan uang pangkal PPDB (T-2303, 2026-12-04)

Tagihan uang pangkal disimpan di `ppdb_entrance_bills` milik pendaftar, terpisah dari invoice siswa dan biaya formulir. Nominal per gelombang serta tenggat satu bulan kalender WITA dibekukan pada pengumuman pertama; pengumuman ulang tidak meresetnya. Penanda terlambat hanya informasi, tanpa gugur otomatis.

`ppdb_applicants.status=paid` adalah pelunasan formulir; `reregistered_at` adalah konfirmasi daftar ulang. Keduanya tidak mengisi `ppdb_entrance_bills.paid_at`, tidak mencatat pemasukan uang pangkal, dan tidak boleh dipakai sebagai bukti pelunasannya.

### Pelunasan uang pangkal (T-2304, 2026-12-04)

- Purpose `ppdb_entrance_fee` (`PPE-` + ULID) terikat ke `ppdb_entrance_bill_id` dan `ppdb_applicant_id`. Nominal diambil dari `ppdb_entrance_bills.amount` (dibekukan); order `pending` belum kedaluwarsa dipakai ulang (`PaymentOrderService::createForPpdbEntrance`).
- Kasir (`PpdbEntrancePaymentService::payCash`) dan gateway (`settleGateway`) memakai satu jalur pencatatan kas `source_type=ppdb_entrance_fee` di bawah urutan kunci seragam **`wave → applicant → bill → order`** (diterapkan juga di `MidtransNotificationProcessor::lockOrderForReconcile` untuk webhook, rekonsiliasi, dan `ExpirePaymentOrders`), sehingga balapan kasir/gateway bebas deadlock dan hanya mencatat satu entri kas.
- Pembayaran baru setelah tenggat (`due_at`) wajib persetujuan panitia beralasan (`approveLate`). Dana Midtrans yang terkonfirmasi terlambat tanpa persetujuan ditandai `review_reason=late_payment` dan ditahan dari pelunasan sampai panitia menyetujui lalu direkonsiliasi ulang. Order ganda ditandai `overpaid` (bukan pemasukan kedua). Koreksi kelulusan ditahan setelah ada order/pelunasan uang pangkal.
- Pembatalan & penerbitan ulang tagihan daftar ulang (T-2431 / ADR-067): tagihan yang belum lunas dan tanpa uang masuk dapat dibatalkan (`PpdbEntranceBillService::voidBill`, mengisi `voided_at`/`voided_by`/`void_reason` dan membatalkan order `ppdb_entrance_fee` `pending` di bawah kunci `wave → applicant → bill → order`). Order yang sudah dibatalkan tetapi kemudian terkonfirmasi `settlement`/`capture` di Midtrans tetap diproses sebagai `overpaid` untuk ditinjau tanpa melunasi tagihan batal. `reissueBill` membatalkan tagihan lama dan menerbitkan tagihan baru dengan tarif gelombang terkini serta tenggat tagihan lama dalam satu transaksi.

### SPP bulan pertama pada tagihan daftar ulang (T-2413)

- Panitia dapat memilih jenis SPP aktif dari unit gelombang. Saat tagihan terbit, aplikasi menyimpan nominal uang pangkal, ID jenis SPP, tarif SPP saat itu, dan periode bulan mulai tahun ajaran. Total daftar ulang adalah penjumlahan kedua nominal. Pengumuman ulang mempertahankan rincian dan total tagihan yang sudah terbit.
- Kasir dan Midtrans memproses total tagihan yang dibekukan. Midtrans menerima satu baris untuk uang pangkal dan satu baris untuk SPP bila dipilih. Dalam transaksi pelunasan, komponen uang pangkal masuk ke pos Uang Pangkal PPDB dan SPP masuk ke pos pendapatan jenis SPP yang dipilih. Kedua entri merujuk ke tagihan daftar ulang yang sama. Kunci dan penanda pelunasan tagihan melindungi kedua entri dari pengulangan. Entri SPP memakai `source_type=ppdb_first_month_spp` dan, seperti entri uang pangkal, terkunci dari koreksi manual Buku Kas (`CashEntry::LOCKED_SOURCES`).
- Konversi mencatat invoice SPP bulan pertama sebagai lunas dari pembayaran daftar ulang yang sudah tercatat di kas. Penerbitan massal melewati kombinasi siswa, jenis SPP, dan bulan yang sudah lunas lewat PPDB. Tagihan tanpa pilihan SPP, termasuk tagihan yang terbit sebelum migrasi, berisi uang pangkal saja.

### Rincian komponen uang pangkal (ADR-059)

- Panitia mengisi komponen uang pangkal per kelamin (nama + nominal bebas) dan boleh mengetik nominal SPP bulan pertama untuk jenis SPP yang dipilih. Saat terbit, tagihan membekukan daftar komponen (`entrance_lines`), `entrance_amount` = jumlah komponen kelamin pendaftar, dan `spp_amount` = nominal ketikan atau tarif jenis SPP.
- Komponen hanya rincian tampilan: seluruhnya tetap satu entri kas di pos Uang Pangkal PPDB dan satu baris uang pangkal di Midtrans. Jalur SPP tidak berubah.

### Pengumuman per pendaftar (ADR-060, T-2415)

- Pada gelombang bertahap yang tidak diumumkan per gelombang, keputusan Lulus/Tidak lulus panitia (satu pendaftar atau massal) langsung mengisi `ppdb_applicants.result_announced_at`. Untuk yang lulus, tagihan daftar ulang terbit di transaksi yang sama (`PpdbEntranceBillService::issueForApplicant`, kunci **`wave → applicant`** dipegang pemanggil) dengan rincian ADR-059 dibekukan dan `due_at` = akhir hari WITA `result_announced_at` + 1 bulan kalender. Tanpa uang pangkal yang diatur, keputusan Lulus ditolak dan tidak ada yang tersimpan.
- Pemeriksaan bayar (kasir, order Midtrans, settlement) memakai `PpdbApplicant::isResultAnnounced()` (per pendaftar atau `announced_at` gelombang lama). Kebijakan kursi/gugur T-2414 tidak berubah: tetap dihitung dari `ppdb_entrance_bills.due_at` per tagihan; tugas harian kini memeriksa semua gelombang bertahap ber-batas akhir yang punya tagihan.
- Koreksi Tidak lulus → Lulus setelah diumumkan dihitung pengumuman baru (tenggat satu bulan dari koreksi). Perubahan keputusan tetap ditolak bila sudah ada order atau pelunasan uang pangkal; kembali ke "Belum dinilai" ditolak.

### Kuota dan batas akhir daftar ulang (T-2414)

- Panitia menetapkan batas akhir per gelombang. Pembayaran masih dapat diproses sampai akhir tanggal tersebut (WITA). Gelombang dengan batas akhir aktif menerima pembayaran lewat tenggat standar selama masih tersedia kursi. Gelombang yang belum mengisi batas akhir tetap memakai persetujuan keterlambatan yang ada.
- Di bawah kunci gelombang, kursi dihitung dari pendaftar lulus yang belum gugur dan sudah lunas, ditambah pendaftar lulus yang tagihannya belum lunas tetapi masih dalam tenggat standar. Pemeriksaan berlaku di kasir, saat membuat order, dan saat memproses dana Midtrans. Jika kuota penuh, pendaftar yang masih dalam tenggat standar tetap dapat membayar sebelum batas akhir.
- Dana Midtrans yang terkonfirmasi ketika pembayaran terlambat ditolak karena kuota, atau ketika batas akhir sudah lewat, ditandai `ppdb_quota_full` atau `ppdb_final_deadline` untuk tinjauan pengembalian. Order mencatat bahwa gateway menerima dana. Tagihan tetap belum lunas, sehingga kursi, tahap persyaratan, dan kas pelunasan tidak berubah.
- `ppdb:disqualify-reregistration` berjalan tiap hari pukul 00.05 WITA. Pelunasan juga segera memeriksa pendaftar lain di gelombang yang sama. Ketika kuota penuh, pendaftar terlambat yang belum membayar gugur. Setelah batas akhir, semua pendaftar lulus yang belum lunas gugur. Proses menyimpan alasan, audit, dan notifikasi secara idempoten.
