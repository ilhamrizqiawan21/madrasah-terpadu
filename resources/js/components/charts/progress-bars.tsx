import type { Accent } from '@/components/app/accent';
import { accentClass } from '@/components/app/accent';
import { MoneyText } from '@/components/app/money-text';
import { cn } from '@/lib/utils';

export type ProgressItem = {
    label: string;
    sublabel?: string;
    value: number;
    /** Target/pagu. Tanpa target, panjang batang relatif terhadap nilai terbesar. */
    target?: number;
};

/**
 * Batang horizontal berperingkat: realisasi terhadap target (serapan, capaian) atau perbandingan
 * besaran antar kategori. Satu seri satu warna; nilai dan persen ditulis dengan tinta teks.
 */
export function ProgressBars({
    items,
    accent = 'teal',
    limit = 8,
    emptyText = 'Belum ada data.',
    unit,
}: {
    items: ProgressItem[];
    accent?: Accent;
    limit?: number;
    emptyText?: string;
    /** Satuan angka biasa (mis. "kali"); tanpa satuan, nilai ditulis sebagai rupiah. */
    unit?: string;
}) {
    if (items.length === 0) {
        return <p className="text-sm text-muted-foreground">{emptyText}</p>;
    }
    const shown = items.slice(0, limit);
    const max = Math.max(1, ...shown.map((i) => i.target ?? i.value));

    return (
        <ul className="space-y-3">
            {shown.map((item) => {
                const base = item.target ?? max;
                const pct = base > 0 ? (item.value / base) * 100 : 0;

                return (
                    <li key={item.label + (item.sublabel ?? '')}>
                        <div className="mb-1 flex items-baseline justify-between gap-3 text-sm">
                            <span className="min-w-0 truncate">
                                {item.label}
                                {item.sublabel && (
                                    <span className="ml-1.5 text-xs text-muted-foreground">
                                        {item.sublabel}
                                    </span>
                                )}
                            </span>
                            <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                {unit ? (
                                    <span className="font-medium text-foreground">
                                        {item.value.toLocaleString('id-ID')}{' '}
                                        {unit}
                                    </span>
                                ) : (
                                    <MoneyText
                                        amount={item.value}
                                        className="font-medium text-foreground"
                                    />
                                )}
                                {item.target !== undefined && (
                                    <> · {Math.round(pct)}%</>
                                )}
                            </span>
                        </div>
                        <div
                            className={cn(
                                'h-2 overflow-hidden rounded-full',
                                accentClass[accent].chip,
                            )}
                            role="img"
                            aria-label={`${item.label}: ${Math.round(pct)} persen`}
                        >
                            <div
                                className={cn(
                                    'h-full rounded-full',
                                    accentClass[accent].bar,
                                )}
                                style={{ width: `${Math.min(100, pct)}%` }}
                            />
                        </div>
                    </li>
                );
            })}
            {items.length > limit && (
                <li className="text-xs text-muted-foreground">
                    +{items.length - limit} lainnya di tabel di bawah.
                </li>
            )}
        </ul>
    );
}
