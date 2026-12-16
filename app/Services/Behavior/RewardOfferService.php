<?php

declare(strict_types=1);

namespace App\Services\Behavior;

use App\Models\RewardOffer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kelola penawaran reward: berapa poin kebaikan ditukar menjadi voucher kantin
 * berapa rupiah, masa berlaku, stok, dan unit yang berhak.
 */
class RewardOfferService
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): RewardOffer
    {
        $payload = $this->validateAndNormalize($data);

        return DB::transaction(function () use ($actor, $payload): RewardOffer {
            $offer = RewardOffer::query()->create($payload);

            $this->audit->record(
                action: 'reward_offer.created',
                subject: $offer,
                after: $offer->only(['unit_id', 'name', 'cost_points', 'voucher_amount', 'voucher_valid_days', 'stock', 'is_active']),
                userId: $actor->id,
            );

            return $offer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, RewardOffer $offer, array $data): RewardOffer
    {
        $payload = $this->validateAndNormalize($data);

        return DB::transaction(function () use ($actor, $offer, $payload): RewardOffer {
            $before = $offer->only(['unit_id', 'name', 'cost_points', 'voucher_amount', 'voucher_valid_days', 'stock', 'is_active']);
            $offer->update($payload);

            $this->audit->record(
                action: 'reward_offer.updated',
                subject: $offer,
                before: $before,
                after: $offer->only(['unit_id', 'name', 'cost_points', 'voucher_amount', 'voucher_valid_days', 'stock', 'is_active']),
                userId: $actor->id,
            );

            return $offer;
        });
    }

    /**
     * ID penawaran yang sudah pernah ditukar (penukaran menautkan voucher kantin).
     *
     * @return array<int, true>
     */
    public function redeemedOfferIds(): array
    {
        $used = [];
        DB::table('reward_redemptions')->distinct()->pluck('reward_offer_id')
            ->each(function (mixed $id) use (&$used): void {
                $used[(int) $id] = true;
            });

        return $used;
    }

    /** Alasan penawaran tidak bisa dihapus, atau null bila boleh. */
    public function deleteBlockReason(RewardOffer $offer, ?bool $redeemed = null): ?string
    {
        $redeemed ??= DB::table('reward_redemptions')->where('reward_offer_id', $offer->id)->exists();

        return $redeemed ? 'Sudah pernah ditukar siswa; nonaktifkan saja.' : null;
    }

    /**
     * Hapus penawaran yang belum pernah ditukar (ADR-083). Catatan pemberitahuan
     * "penawaran tersedia" ikut dihapus; isinya hanya penanda agar wali tidak diberi tahu dua kali.
     */
    public function delete(User $actor, RewardOffer $offer): void
    {
        DB::transaction(function () use ($actor, $offer): void {
            $locked = RewardOffer::query()->lockForUpdate()->findOrFail($offer->id);

            $reason = $this->deleteBlockReason($locked);
            if ($reason !== null) {
                throw ValidationException::withMessages(['offer' => $reason]);
            }

            $before = $locked->only(['unit_id', 'name', 'cost_points', 'voucher_amount', 'voucher_valid_days', 'stock', 'is_active']);
            DB::table('reward_offer_notices')->where('reward_offer_id', $locked->id)->delete();
            $locked->delete();

            $this->audit->record(
                action: 'reward_offer.deleted',
                subject: $locked,
                before: $before,
                userId: $actor->id,
            );
        });
    }

    public function toggleActive(User $actor, RewardOffer $offer, bool $isActive): RewardOffer
    {
        return DB::transaction(function () use ($actor, $offer, $isActive): RewardOffer {
            $before = ['is_active' => $offer->is_active];
            $offer->update(['is_active' => $isActive]);

            $this->audit->record(
                action: $isActive ? 'reward_offer.activated' : 'reward_offer.deactivated',
                subject: $offer,
                before: $before,
                after: ['is_active' => $offer->is_active],
                userId: $actor->id,
            );

            return $offer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{unit_id: int|null, name: string, cost_points: int, voucher_amount: int, voucher_valid_days: int, stock: int|null, is_active: bool, redeem_at_canteen: bool, min_balance: int}
     */
    private function validateAndNormalize(array $data): array
    {
        $costPoints = (int) ($data['cost_points'] ?? 0);
        $voucherAmount = (int) ($data['voucher_amount'] ?? 0);
        $validDays = (int) ($data['voucher_valid_days'] ?? 0);
        $stock = isset($data['stock']) && $data['stock'] !== '' ? (int) $data['stock'] : null;

        if ($costPoints <= 0 || $voucherAmount <= 0 || $validDays <= 0) {
            throw ValidationException::withMessages([
                'cost_points' => 'Biaya poin, nilai voucher, dan masa berlaku harus lebih dari 0.',
            ]);
        }

        if ($stock !== null && $stock < 0) {
            throw ValidationException::withMessages([
                'stock' => 'Stok tidak boleh negatif.',
            ]);
        }

        return [
            'unit_id' => isset($data['unit_id']) && $data['unit_id'] !== '' ? (int) $data['unit_id'] : null,
            'name' => trim((string) ($data['name'] ?? '')),
            'cost_points' => $costPoints,
            'voucher_amount' => $voucherAmount,
            'voucher_valid_days' => $validDays,
            'stock' => $stock,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'redeem_at_canteen' => (bool) ($data['redeem_at_canteen'] ?? false),
            'min_balance' => max(0, (int) ($data['min_balance'] ?? 0)),
        ];
    }
}
