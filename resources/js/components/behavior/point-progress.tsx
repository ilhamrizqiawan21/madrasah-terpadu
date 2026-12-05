import { Store } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Series } from '@/components/charts/chart-card';
import { ChartCard } from '@/components/charts/chart-card';
import { ColumnChart } from '@/components/charts/column-chart';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';

/** Payload `StudentPointSummaryService::monthly()` (ADR-060). */
export type MonthlyPoints = { month: string; merit: number; violation: number };

/** Payload `StudentPointSummaryService::offers()`: kelayakan kantin = max(biaya, minimal saldo). */
export type PointOffer = {
    id: number;
    name: string;
    cost_points: number;
    voucher_amount: number;
    voucher_valid_days: number;
    at_canteen: boolean;
    needed: number;
    shortfall: number;
    eligible: boolean;
};

const SERIES: Series[] = [
    { key: 'merit', label: 'Kebaikan & prestasi', accent: 'teal' },
    { key: 'violation', label: 'Pelanggaran', accent: 'orange' },
];

const monthShort = (month: string): string =>
    new Intl.DateTimeFormat('id-ID', { month: 'short', timeZone: 'UTC' })
        .format(new Date(`${month}-15T12:00:00Z`))
        .replace('.', '');

export function PointProgressChart({
    monthly,
    subject,
}: {
    monthly: MonthlyPoints[];
    subject: string;
}) {
    if (monthly.length === 0) {
        return null;
    }

    return (
        <ChartCard
            title="Perkembangan poin"
            description="Poin yang diperoleh tiap bulan pada tahun ajaran ini."
            series={SERIES}
        >
            <ColumnChart
                data={monthly.map((m) => ({
                    label: monthShort(m.month),
                    values: { merit: m.merit, violation: m.violation },
                }))}
                series={SERIES}
                money={false}
                height={180}
                ariaLabel={`Perkembangan poin ${subject} per bulan: ${monthly
                    .map(
                        (m) =>
                            `${monthShort(m.month)} kebaikan ${m.merit}, pelanggaran ${m.violation}`,
                    )
                    .join('; ')}`}
            />
        </ChartCard>
    );
}

/**
 * Satu baris penawaran reward. Penawaran kantin tidak punya tombol: ditukar langsung di kasir
 * dengan kartu siswa (ADR-031). `action` hanya dipakai untuk penawaran lewat persetujuan BK.
 */
export function PointOfferRow({
    offer,
    action,
}: {
    offer: PointOffer;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <p className="font-medium">{offer.name}</p>
                    {offer.at_canteen && (
                        <StatusBadge variant="default">
                            <Store aria-hidden className="mr-1 size-3" />
                            Tukar di kasir kantin
                        </StatusBadge>
                    )}
                </div>
                <p className="text-xs text-muted-foreground">
                    {offer.cost_points} poin →{' '}
                    <MoneyText amount={offer.voucher_amount} /> · berlaku{' '}
                    {offer.voucher_valid_days} hari
                    {offer.needed > offer.cost_points &&
                        ` · minimal saldo ${offer.needed} poin`}
                </p>
            </div>
            <div className="shrink-0">
                {offer.at_canteen || !action ? (
                    offer.eligible ? (
                        <StatusBadge variant="success">
                            {offer.at_canteen
                                ? 'Bisa ditukar sekarang'
                                : 'Poin cukup'}
                        </StatusBadge>
                    ) : (
                        <StatusBadge variant="muted">
                            Kurang {offer.shortfall} poin
                        </StatusBadge>
                    )
                ) : (
                    action
                )}
            </div>
        </div>
    );
}
