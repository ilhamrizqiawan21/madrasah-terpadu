<?php

declare(strict_types=1);

namespace App\Services\Behavior;

use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Models\PointRule;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kelola aturan poin (tata tertib): kode, nama, kategori (pelanggaran/prestasi/kebaikan), poin.
 *
 * Aturan yang belum pernah dipakai boleh dihapus; yang sudah dipakai hanya dinonaktifkan,
 * karena catatan lama merujuk ke aturannya (ADR-083). Kode unik per unit; unit_id null =
 * berlaku semua unit. Beberapa kode dipakai otomatis oleh sistem: `TGS-TELAT*` (tugas
 * terlambat), `PRS-*` (prestasi), `KBR-KELAS-*` (kebersihan kelas). Jangan ganti kodenya,
 * cukup ubah poinnya atau nonaktifkan; aturan sistem tidak bisa dihapus.
 */
class PointRuleService
{
    /** Awalan kode yang dipakai otomatis oleh sistem. */
    public const array SYSTEM_CODE_PREFIXES = ['TGS-TELAT', 'PRS-', 'KBR-KELAS-'];

    /** Tabel yang menautkan aturan poin lewat `point_rule_id`. */
    private const array USAGE_TABLES = ['behavior_records', 'class_cleanliness_awards'];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): PointRule
    {
        $normalized = $this->normalizeAndValidate($data);

        return DB::transaction(function () use ($actor, $normalized): PointRule {
            $rule = PointRule::query()->create($normalized);

            $this->audit->record(
                action: 'point_rule.created',
                subject: $rule,
                after: $rule->only(['unit_id', 'code', 'name', 'category', 'level', 'severity', 'points', 'is_active']),
                userId: $actor->id,
            );

            return $rule;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, PointRule $rule, array $data): PointRule
    {
        $normalized = $this->normalizeAndValidate($data, $rule->id);

        return DB::transaction(function () use ($actor, $rule, $normalized): PointRule {
            $before = $rule->only(['unit_id', 'code', 'name', 'category', 'level', 'severity', 'points', 'is_active']);
            $rule->update($normalized);

            $this->audit->record(
                action: 'point_rule.updated',
                subject: $rule,
                before: $before,
                after: $rule->only(['unit_id', 'code', 'name', 'category', 'level', 'severity', 'points', 'is_active']),
                userId: $actor->id,
            );

            return $rule;
        });
    }

    public function toggleActive(User $actor, PointRule $rule, bool $isActive): PointRule
    {
        return DB::transaction(function () use ($actor, $rule, $isActive): PointRule {
            $before = ['is_active' => $rule->is_active];
            $rule->update(['is_active' => $isActive]);

            $this->audit->record(
                action: $isActive ? 'point_rule.activated' : 'point_rule.deactivated',
                subject: $rule,
                before: $before,
                after: ['is_active' => $rule->is_active],
                userId: $actor->id,
            );

            return $rule;
        });
    }

    public static function isSystemCode(string $code): bool
    {
        foreach (self::SYSTEM_CODE_PREFIXES as $prefix) {
            if (str_starts_with($code, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ID aturan (dari daftar yang diberikan) yang sudah dirujuk catatan lain.
     *
     * @param  list<int>  $ruleIds
     * @return array<int, true>
     */
    public function usedRuleIds(array $ruleIds): array
    {
        $used = [];
        if ($ruleIds === []) {
            return $used;
        }

        foreach (self::USAGE_TABLES as $table) {
            DB::table($table)->whereIn('point_rule_id', $ruleIds)->distinct()->pluck('point_rule_id')
                ->each(function (mixed $id) use (&$used): void {
                    $used[(int) $id] = true;
                });
        }

        return $used;
    }

    /** Alasan aturan tidak bisa dihapus, atau null bila boleh. */
    public function deleteBlockReason(PointRule $rule, ?bool $used = null): ?string
    {
        if (self::isSystemCode($rule->code)) {
            return 'Aturan sistem dipakai otomatis; ubah poinnya atau nonaktifkan.';
        }

        $used ??= isset($this->usedRuleIds([$rule->id])[$rule->id]);

        return $used ? 'Sudah dipakai di catatan siswa; nonaktifkan saja.' : null;
    }

    public function delete(User $actor, PointRule $rule): void
    {
        DB::transaction(function () use ($actor, $rule): void {
            $locked = PointRule::query()->lockForUpdate()->findOrFail($rule->id);

            $reason = $this->deleteBlockReason($locked);
            if ($reason !== null) {
                throw ValidationException::withMessages(['rule' => $reason]);
            }

            $before = $locked->only(['unit_id', 'code', 'name', 'category', 'level', 'severity', 'points', 'is_active']);
            $locked->delete();

            $this->audit->record(
                action: 'point_rule.deleted',
                subject: $locked,
                before: $before,
                userId: $actor->id,
            );
        });
    }

    /**
     * @return array{created: int, updated: int, errors: list<string>}
     */
    public function import(User $actor, UploadedFile $file, ?int $unitId): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $reader = $extension === 'csv' ? new CsvReader : new XlsxReader;

        $created = 0;
        $updated = 0;
        $errors = [];

        try {
            $reader->open($file->getRealPath());

            DB::transaction(function () use ($reader, $actor, $unitId, &$created, &$updated, &$errors): void {
                $headerMap = null;

                foreach ($reader->getSheetIterator() as $sheet) {
                    foreach ($sheet->getRowIterator() as $rowIndex => $row) {
                        $cells = array_values(array_map(
                            static fn (mixed $value): string => (is_scalar($value) || $value === null) ? trim((string) $value) : '',
                            $row->toArray()
                        ));

                        if ($headerMap === null) {
                            $headerMap = $this->resolveHeaderMap($cells);
                            if ($headerMap === null) {
                                throw ValidationException::withMessages([
                                    'file' => 'Header wajib memuat kolom kode, nama, kategori, dan poin.',
                                ]);
                            }

                            continue;
                        }

                        if (implode('', $cells) === '') {
                            continue;
                        }

                        $code = mb_strtoupper($cells[$headerMap['kode']] ?? '');
                        $name = $cells[$headerMap['nama']] ?? '';
                        $rawCategory = $cells[$headerMap['kategori']] ?? '';
                        $level = $headerMap['level'] !== null ? trim($cells[$headerMap['level']] ?? '') : '';
                        $rawSeverity = $headerMap['tingkat'] !== null ? trim($cells[$headerMap['tingkat']] ?? '') : '';
                        $rawPoints = $cells[$headerMap['poin']] ?? '';

                        $category = PointCategory::fromInput($rawCategory);
                        $points = is_numeric($rawPoints) ? (int) $rawPoints : 0;

                        if ($code === '' || $name === '' || $category === null || $points <= 0) {
                            $errors[] = "Baris {$rowIndex}: data tidak valid (kode, nama, kategori, atau poin <= 0).";

                            continue;
                        }

                        $severity = null;
                        if ($category === PointCategory::Violation) {
                            if ($rawSeverity !== '') {
                                $parsedSeverity = PointSeverity::fromInput($rawSeverity);
                                if ($parsedSeverity === null) {
                                    $errors[] = "Baris {$rowIndex}: tingkat keparahan tidak valid (gunakan ringan, sedang, atau berat).";

                                    continue;
                                }
                                $severity = $parsedSeverity->value;
                            } else {
                                $severity = PointSeverity::Ringan->value;
                            }
                        }

                        $existing = PointRule::query()
                            ->where('code', $code)
                            ->when(
                                $unitId === null,
                                fn ($q) => $q->whereNull('unit_id'),
                                fn ($q) => $q->where('unit_id', $unitId)
                            )
                            ->first();

                        $payload = [
                            'unit_id' => $unitId,
                            'code' => $code,
                            'name' => $name,
                            'category' => $category->value,
                            'level' => $category === PointCategory::Achievement && $level !== '' ? $level : null,
                            'severity' => $severity,
                            'points' => $points,
                            'is_active' => true,
                        ];

                        if ($existing !== null) {
                            $existing->update($payload);
                            $updated++;
                        } else {
                            PointRule::query()->create($payload);
                            $created++;
                        }
                    }

                    break;
                }

                $this->audit->record(
                    action: 'point_rule.imported',
                    subject: PointRule::class,
                    after: ['unit_id' => $unitId, 'created' => $created, 'updated' => $updated, 'errors_count' => count($errors)],
                    userId: $actor->id,
                );
            });
        } catch (OpenSpoutException $e) {
            throw ValidationException::withMessages([
                'file' => 'Berkas tidak dapat dibaca: '.$e->getMessage(),
            ]);
        } finally {
            $reader->close();
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'errors' => $errors,
        ];
    }

    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(['kode', 'nama', 'kategori', 'level', 'tingkat', 'poin']));
            $writer->addRow(Row::fromValues(['P-01', 'Terlambat masuk sekolah', 'pelanggaran', '', 'ringan', 3]));
            $writer->addRow(Row::fromValues(['PR-01', 'Juara lomba tingkat kabupaten', 'prestasi', 'Kabupaten', '', 20]));
            $writer->addRow(Row::fromValues(['KB-01', 'Menjaga kebersihan kelas', 'kebaikan', '', '', 3]));
            $writer->close();
        }, 'template-aturan-poin.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{unit_id: int|null, code: string, name: string, category: string, level: string|null, severity: string|null, points: int, is_active: bool}
     */
    private function normalizeAndValidate(array $data, ?int $ignoreId = null): array
    {
        $unitId = isset($data['unit_id']) && $data['unit_id'] !== '' ? (int) $data['unit_id'] : null;
        $code = mb_strtoupper(trim((string) ($data['code'] ?? '')));
        $points = (int) ($data['points'] ?? 0);
        $category = PointCategory::from((string) ($data['category'] ?? ''));

        if ($points <= 0) {
            throw ValidationException::withMessages([
                'points' => 'Bobot poin harus lebih dari 0.',
            ]);
        }

        $duplicateExists = PointRule::query()
            ->where('code', $code)
            ->when(
                $unitId === null,
                fn ($q) => $q->whereNull('unit_id'),
                fn ($q) => $q->where('unit_id', $unitId)
            )
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'code' => 'Kode aturan sudah dipakai pada unit ini.',
            ]);
        }

        $level = $category === PointCategory::Achievement && isset($data['level']) && trim((string) $data['level']) !== ''
            ? trim((string) $data['level'])
            : null;

        $severity = null;
        if ($category === PointCategory::Violation) {
            $rawSeverity = isset($data['severity']) && $data['severity'] !== '' ? (string) $data['severity'] : PointSeverity::Ringan->value;
            $severity = PointSeverity::from($rawSeverity)->value;
        }

        return [
            'unit_id' => $unitId,
            'code' => $code,
            'name' => trim($data['name']),
            'category' => $category->value,
            'level' => $level,
            'severity' => $severity,
            'points' => $points,
            'is_active' => $data['is_active'] ?? true,
        ];
    }

    /**
     * @param  list<string>  $cells
     * @return array{kode: int, nama: int, kategori: int, level: int|null, tingkat: int|null, poin: int}|null
     */
    private function resolveHeaderMap(array $cells): ?array
    {
        $normalized = array_map(static fn (string $h): string => mb_strtolower(trim($h)), $cells);
        $kode = array_search('kode', $normalized, true);
        $nama = array_search('nama', $normalized, true);
        $kategori = array_search('kategori', $normalized, true);
        $poin = array_search('poin', $normalized, true);
        $level = array_search('level', $normalized, true);
        $tingkat = array_search('tingkat', $normalized, true);
        if ($tingkat === false) {
            $tingkat = array_search('severity', $normalized, true);
        }

        if ($kode === false || $nama === false || $kategori === false || $poin === false) {
            return null;
        }

        return [
            'kode' => (int) $kode,
            'nama' => (int) $nama,
            'kategori' => (int) $kategori,
            'level' => $level !== false ? (int) $level : null,
            'tingkat' => $tingkat !== false ? (int) $tingkat : null,
            'poin' => (int) $poin,
        ];
    }
}
