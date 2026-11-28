import { useState } from 'react';
import { accentClass } from '@/components/app/accent';
import type { Series } from '@/components/charts/chart-card';
import { cn } from '@/lib/utils';

export type StackedDatum = { label: string; values: Record<string, number> };

/**
 * Batang horizontal 100% bertumpuk per kategori (mis. komposisi hadir/izin/sakit/alpa per rombel).
 * Celah 2 px antar segmen, persen segmen pertama ditulis di kanan, rincian lengkap saat disorot/fokus.
 */
export function StackedBars({
    data,
    series,
    leadKeys,
    limit = 12,
    emptyText = 'Belum ada data pada periode ini.',
}: {
    data: StackedDatum[];
    series: Series[];
    /** Seri yang dijumlah untuk angka persen di kanan (bawaan: seri pertama). */
    leadKeys?: string[];
    limit?: number;
    emptyText?: string;
}) {
    const [active, setActive] = useState<number | null>(null);
    if (data.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                {emptyText}
            </p>
        );
    }
    const shown = data.slice(0, limit);
    const lead = leadKeys ?? [series[0].key];

    return (
        <ul className="space-y-2.5">
            {shown.map((d, i) => {
                const total = series.reduce(
                    (sum, s) => sum + (d.values[s.key] ?? 0),
                    0,
                );
                const pct = (v: number) => (total > 0 ? (v / total) * 100 : 0);
                const leadPct = Math.round(
                    pct(lead.reduce((sum, k) => sum + (d.values[k] ?? 0), 0)),
                );

                return (
                    <li key={d.label} className="relative">
                        <button
                            type="button"
                            onPointerEnter={() => setActive(i)}
                            onPointerLeave={() => setActive(null)}
                            onFocus={() => setActive(i)}
                            onBlur={() => setActive(null)}
                            aria-label={`${d.label}: ${series.map((s) => `${s.label} ${d.values[s.key] ?? 0}`).join(', ')}`}
                            className="grid w-full grid-cols-[minmax(5rem,9rem)_1fr_3rem] items-center gap-3 rounded-md text-left text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <span className="truncate">{d.label}</span>
                            <span className="flex h-3 gap-0.5 overflow-hidden rounded-full bg-muted">
                                {series.map((s) => {
                                    const v = d.values[s.key] ?? 0;
                                    if (v === 0) {
                                        return null;
                                    }

                                    return (
                                        <span
                                            key={s.key}
                                            className={cn(
                                                'h-full',
                                                accentClass[s.accent].bar,
                                            )}
                                            style={{ width: `${pct(v)}%` }}
                                        />
                                    );
                                })}
                            </span>
                            <span className="text-right text-xs font-medium tabular-nums">
                                {leadPct}%
                            </span>
                        </button>
                        {active === i && (
                            <div
                                role="status"
                                className="pointer-events-none absolute top-full right-12 z-10 mt-1 min-w-44 rounded-lg border border-border bg-popover px-3 py-2 text-xs shadow-md"
                            >
                                <p className="mb-1 text-muted-foreground">
                                    {d.label} · {total.toLocaleString('id-ID')}{' '}
                                    catatan
                                </p>
                                {series.map((s) => (
                                    <p
                                        key={s.key}
                                        className="flex items-center justify-between gap-3"
                                    >
                                        <span className="flex items-center gap-1.5 text-muted-foreground">
                                            <span
                                                aria-hidden
                                                className={cn(
                                                    'size-2 rounded-sm',
                                                    accentClass[s.accent].bar,
                                                )}
                                            />
                                            {s.label}
                                        </span>
                                        <span className="font-semibold text-foreground tabular-nums">
                                            {(
                                                d.values[s.key] ?? 0
                                            ).toLocaleString('id-ID')}{' '}
                                            ·{' '}
                                            {Math.round(
                                                pct(d.values[s.key] ?? 0),
                                            )}
                                            %
                                        </span>
                                    </p>
                                ))}
                            </div>
                        )}
                    </li>
                );
            })}
            {data.length > limit && (
                <li className="text-xs text-muted-foreground">
                    +{data.length - limit} rombel lainnya; pilih unit atau
                    rombel untuk mempersempit.
                </li>
            )}
        </ul>
    );
}
