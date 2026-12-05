# AGENTS.md

Instruksi untuk semua agen AI di repo ini (Gemini, Claude, Codex, Cursor, dan lainnya).

0. **Awal sesi: baca `docs/HANDOFF.md`** (keadaan kerja terakhir, apa yang sedang dikerjakan, langkah berikutnya). **Akhir sesi** atau setelah setiap tugas: perbarui dokumen itu agar sesi berikutnya bisa langsung lanjut.
1. Baca `GEMINI.md` (ringkasan operasional) lalu `docs/AI_RULES.md` (aturan mengikat) sebelum menyentuh kode. Aturan itu berlaku untuk semua agen, bukan hanya Gemini.
2. Kerjakan **satu paket** dari `docs/TODO.md` (bagian "Rencana rilis & paket") per putaran, di jalur yang ditugaskan. Di dalam paket: satu tugas selesai (tes + `composer check` + commit) sebelum tugas berikutnya. Aturan rinci: `docs/AI_RULES.md` §2.
3. Untuk pekerjaan UI: baca `docs/DESIGN.md` dan `~/Projects/standar-ui-project/admin-panel-standards/`, **ikuti mockup layar terkait di `docs/mockup/menu.html`** (arahan pemilik), lalu jalankan skill `antislop-ui` sebelum menyatakan selesai.
4. Untuk pembayaran dan dompet: baca `docs/PAYMENTS.md` seluruhnya.
5. `composer check` harus hijau sebelum tugas dinyatakan selesai.
6. **Hierarki AI & Pembagian Peran:**
    - **Claude:** Senior Architect, Shadow Decision Maker (selain User), Desainer UI & Structure, Lead Project di belakang Gemini & Codex, serta Evaluator & Reviewer wajib setiap pekerjaan Gemini & Codex. Keputusan desain baru ditulis sebagai _Usulan_ di `docs/DECISIONS.md`, bukan langsung diimplementasikan sepihak oleh implementator.
    - **Codex:** Senior Software Engineer di bawah Claude.
    - **Gemini:** Implementator Code.
7. **Duplikasi alur aplikasi lama (sejak 2026-11-28): ikuti `docs/LEGACY_DUPLICATION.md`.** Pembagian: Claude = Keuangan Siswa, Pembayaran online, Akuntansi & Kas, Kantin; Gemini = grup menu lainnya. Aplikasi lama hanya-baca.
8. **Efisiensi & Pengujian:** Semua agen dilarang bekerja berputar-putar (maksimal 2 percobaan gagal pada masalah yang sama lalu laporkan ke Claude/User); efisiensi tidak boleh mengorbankan hasil dan kualitas. Jalankan hanya test yang benar-benar diperlukan; untuk suite besar (mis. `pest` penuh), jalankan secara **paralel** (`./vendor/bin/pest --parallel`) bila aman dengan setup DB uji. Gunakan skill `antislop` / `antislop-ui` dan `playwright-cli` untuk pekerjaan UI mengacu pada `~/Projects/standar-ui-project`.

## Pekerjaan UI

Ikuti aturan UI global agen (Codex: `~/.codex/AGENTS.md` §3, Gemini: `~/.gemini/config/GEMINI.md` §2): antislop mode `during`, jangan mengarang arah desain, laporan wajib berisi `## Design Gate`. Sumber arah desain project ini:

- `docs/DESIGN.md`, mockup `docs/mockup/menu.html`, dan `/home/ilhamzp/Projects/standar-ui-project/projects/madrasah-terpadu/` (`theme.md`). Komponen di `resources/js/components/` (shadcn/ui).
