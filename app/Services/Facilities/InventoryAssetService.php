<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Models\InventoryAsset;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Penulis tunggal inventaris aset & sarana sekolah.
 */
final class InventoryAssetService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     unit_id: int,
     *     code: string,
     *     name: string,
     *     category: string,
     *     location?: string|null,
     *     quantity: int,
     *     condition: string,
     *     acquired_on?: string|null,
     *     notes?: string|null,
     * }  $data
     */
    public function create(array $data, User $actor): InventoryAsset
    {
        return DB::transaction(function () use ($data, $actor): InventoryAsset {
            $code = Str::upper(trim($data['code']));
            $exists = InventoryAsset::query()
                ->where('unit_id', $data['unit_id'])
                ->where('code', $code)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['code' => 'Kode aset sudah digunakan di unit ini.']);
            }

            $asset = InventoryAsset::query()->create([
                'unit_id' => $data['unit_id'],
                'code' => $code,
                'name' => trim($data['name']),
                'category' => trim($data['category']),
                'location' => isset($data['location']) && trim($data['location']) !== '' ? trim($data['location']) : null,
                'quantity' => $data['quantity'],
                'condition' => $data['condition'],
                'acquired_on' => $data['acquired_on'] ?? null,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
            ]);

            $this->auditLogger->record(
                action: 'created',
                subject: $asset,
                after: ['code' => $asset->code, 'name' => $asset->name],
                userId: $actor->id,
            );

            return $asset;
        });
    }

    /**
     * @param  array{
     *     unit_id: int,
     *     code: string,
     *     name: string,
     *     category: string,
     *     location?: string|null,
     *     quantity: int,
     *     condition: string,
     *     acquired_on?: string|null,
     *     notes?: string|null,
     * }  $data
     */
    public function update(InventoryAsset $asset, array $data, User $actor): InventoryAsset
    {
        return DB::transaction(function () use ($asset, $data, $actor): InventoryAsset {
            $code = Str::upper(trim($data['code']));
            $exists = InventoryAsset::query()
                ->where('unit_id', $data['unit_id'])
                ->where('code', $code)
                ->whereKeyNot($asset->id)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['code' => 'Kode aset sudah digunakan di unit ini.']);
            }

            $before = ['code' => $asset->code, 'name' => $asset->name, 'condition' => $asset->condition];

            $asset->forceFill([
                'unit_id' => $data['unit_id'],
                'code' => $code,
                'name' => trim($data['name']),
                'category' => trim($data['category']),
                'location' => isset($data['location']) && trim($data['location']) !== '' ? trim($data['location']) : null,
                'quantity' => $data['quantity'],
                'condition' => $data['condition'],
                'acquired_on' => $data['acquired_on'] ?? null,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
            ])->save();

            $this->auditLogger->record(
                action: 'updated',
                subject: $asset,
                before: $before,
                after: ['code' => $asset->code, 'name' => $asset->name, 'condition' => $asset->condition],
                userId: $actor->id,
            );

            return $asset;
        });
    }

    public function delete(InventoryAsset $asset, User $actor): void
    {
        DB::transaction(function () use ($asset, $actor): void {
            $this->auditLogger->record(
                action: 'deleted',
                subject: $asset,
                before: ['code' => $asset->code, 'name' => $asset->name],
                userId: $actor->id,
            );

            $asset->delete();
        });
    }
}
