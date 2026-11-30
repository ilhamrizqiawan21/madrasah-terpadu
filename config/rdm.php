<?php

declare(strict_types=1);

/*
| Tata letak template nilai RDM (ADR-043). Diambil dari template asli RDM v3.1 yang dipetakan
| di proyek rapor-sts. Revisi RDM berikutnya cukup menambah versi baru di sini.
*/
return [
    'version' => '3.1',

    'versions' => [
        '3.1' => [
            'summative_title' => 'Template Nilai Sumatif',
            'summative_sheet' => 'SUM :n',
            'test_title' => 'Template :code',
            'test_sheet' => ':code 1',
            // Baris (1-based) tempat judul, nama/kelas-mapel, materi, header, dan data pertama.
            'rows' => ['title' => 1, 'name' => 2, 'topic' => 3, 'header' => 6, 'data' => 7],
            'header' => ['No', 'ID Siswa', 'NIS', 'Nisn', 'Nama', 'Nilai'],
            // Lebar kolom A–F; kolom B (ID Siswa, token RDM) disembunyikan seperti di template asli.
            'widths' => [9.14, 19.29, 12, 16.14, 47.57, 9.86],
            'hidden_columns' => [2],
        ],
    ],
];
