<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

final class PpdbRequirementPreset
{
    /** @return list<array{key: string, label: string, type: string, is_required: bool, help_text: string|null}> */
    public static function forUnit(string $unit): array
    {
        if (! in_array($unit, ['MI', 'RA'], true)) {
            return [];
        }
        $fields = [
            'nik' => ['NIK calon siswa', true],
            'nisn' => ['NISN jika sudah memiliki', false],
            'nama_lengkap' => ['Nama lengkap sesuai dokumen kelahiran', true],
            'tempat_lahir' => ['Tempat lahir', true],
            'tanggal_lahir' => ['Tanggal lahir', true],
            'jenis_kelamin' => ['Jenis kelamin', true],
            'agama' => ['Agama', false],
            'kewarganegaraan' => ['Kewarganegaraan', false],
            'kebutuhan_khusus' => ['Kebutuhan khusus atau disabilitas jika ada', false],
            'nomor_kk' => ['Nomor Kartu Keluarga', true],
            'alamat' => ['Alamat lengkap, RT/RW, desa, kecamatan, kabupaten, provinsi dan kode pos', true],
            'tempat_tinggal' => ['Status tempat tinggal', false],
            'anak_ke' => ['Anak keberapa dan jumlah saudara', false],
            'nama_ayah' => ['Nama ayah kandung', false],
            'status_ayah' => ['Status ayah kandung', false],
            'nik_ayah' => ['NIK ayah kandung', false],
            'tempat_lahir_ayah' => ['Tempat lahir ayah', false],
            'tanggal_lahir_ayah' => ['Tanggal lahir ayah', false],
            'pendidikan_ayah' => ['Pendidikan ayah', false],
            'pekerjaan_ayah' => ['Pekerjaan ayah', false],
            'penghasilan_ayah' => ['Penghasilan ayah per bulan', false],
            'nama_ibu' => ['Nama ibu kandung', true],
            'status_ibu' => ['Status ibu kandung', false],
            'nik_ibu' => ['NIK ibu kandung', false],
            'tempat_lahir_ibu' => ['Tempat lahir ibu', false],
            'tanggal_lahir_ibu' => ['Tanggal lahir ibu', false],
            'pendidikan_ibu' => ['Pendidikan ibu', false],
            'pekerjaan_ibu' => ['Pekerjaan ibu', false],
            'penghasilan_ibu' => ['Penghasilan ibu per bulan', false],
            'wali' => ['Nama dan hubungan wali jika diasuh wali', false],
            'nik_wali' => ['NIK wali jika diasuh wali', false],
            'pendidikan_wali' => ['Pendidikan wali', false],
            'pekerjaan_wali' => ['Pekerjaan wali', false],
            'penghasilan_wali' => ['Penghasilan wali per bulan', false],
            'alamat_orangtua' => ['Alamat orang tua jika berbeda dengan calon siswa', false],
            'alamat_wali' => ['Alamat wali jika diasuh wali', false],
            'kip' => ['Nomor KIP jika memiliki', false],
            'kks_pkh' => ['Nomor KKS atau PKH jika memiliki', false],
            'kontak' => ['Nomor HP orang tua atau wali', true],
            'sekolah_asal' => ['Nama, jenis dan NPSN/NSM sekolah asal jika pernah sekolah', false],
            'transportasi' => ['Transportasi dan jarak ke madrasah', false],
        ];
        $items = [];
        foreach ($fields as $key => [$label, $required]) {
            $items[] = ['key' => $key, 'label' => $label, 'type' => 'text', 'is_required' => $required, 'help_text' => null];
        }
        foreach (['kartu_keluarga' => ['Kartu Keluarga', true], 'akta_lahir' => ['Akta atau surat keterangan kelahiran', true], 'identitas_wali' => ['Identitas orang tua atau wali', false], 'pasfoto' => ['Pasfoto calon siswa', false]] as $key => [$label, $required]) {
            $items[] = ['key' => $key, 'label' => $label, 'type' => 'file', 'is_required' => $required, 'help_text' => null];
        }

        return $items;
    }
}
