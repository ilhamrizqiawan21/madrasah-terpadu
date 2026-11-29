{{-- Gaya dasar semua dokumen PDF (DomPDF). Warna netral; aksen hijau madrasah hanya di garis kop dan judul tabel. --}}
@page { margin: {{ $margin ?? '14mm 14mm 16mm 14mm' }}; }
* { box-sizing: border-box; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.45; color: #1f2933; margin: 0; }
h1, h2, h3 { margin: 0; }
.doc-title { text-align: center; font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; margin: 10px 0 2px; }
.doc-subtitle { text-align: center; font-size: 9.5px; color: #52606d; margin-bottom: 10px; }
.doc-number { text-align: center; font-size: 10px; margin-bottom: 10px; }
.muted { color: #616e7c; }
.small { font-size: 8.5px; }
.right { text-align: right; }
.center { text-align: center; }
.bold { font-weight: bold; }
.num { text-align: right; white-space: nowrap; }
table.grid { width: 100%; border-collapse: collapse; }
table.grid th, table.grid td { border: 0.6px solid #9aa5b1; padding: 4px 5px; vertical-align: top; }
table.grid thead th { background: #e8f1ec; color: #12372a; font-weight: bold; text-align: center; font-size: 9px; }
table.grid tbody tr:nth-child(even) td { background: #f7f9f8; }
table.grid tfoot td { font-weight: bold; background: #eef2f0; }
table.grid td.no { width: 22px; text-align: center; color: #52606d; }
table.kv { border-collapse: collapse; }
table.kv td { padding: 2px 6px 2px 0; vertical-align: top; }
table.kv td.k { color: #52606d; white-space: nowrap; }
table.kv td.sep { width: 8px; }
.empty { text-align: center; color: #7b8794; padding: 14px; }
.doc-footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5px; color: #7b8794; border-top: 0.5px solid #cbd2d9; padding-top: 3px; }
.box { border: 0.6px solid #9aa5b1; border-radius: 3px; padding: 8px 10px; }
.badge { display: inline-block; padding: 1px 6px; border-radius: 8px; font-size: 8.5px; font-weight: bold; }
.badge-ok { background: #dff3e6; color: #1b5e3a; }
.badge-warn { background: #fdf1d8; color: #8a5a00; }
.badge-bad { background: #fbe3e3; color: #9b1c1c; }
