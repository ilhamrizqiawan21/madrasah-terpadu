import { useState } from 'react';
import { accentClass } from '@/components/app/accent';
import type { Series } from '@/components/charts/chart-card';
import { compactRupiah, niceTicks } from '@/components/charts/format';
import { formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';

export type ColumnDatum = { label: string; values: Record<string, number> };

/**
 * Kolom berkelompok per kategori (mis. masuk vs keluar per bulan). Satu sumbu, kolom ≤ 24 px,
 * ujung data membulat 4 px, celah 2 px antar kolom, tooltip per kelompok saat disorot/fokus.
 */
export function ColumnChart({
    data,
    series,
    height = 220,
    money = true,
    ariaLabel,
}: {
    data: ColumnDatum[];
    series: Series[];
    height?: number;
    money?: boolean;
    ariaLabel: string;
}) {
    const [active, setActive] = useState<number | null>(null);
    const max = Math.max(
        0,
        ...data.flatMap((d) => series.map((s) => d.values[s.key] ?? 0)),
    );
    if (max === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                Belum ada data pada periode ini.
            </p>
        );
    }
    const ticks = niceTicks(max);
    const top = ticks[ticks.length - 1] || 1;
    const fmtAxis = (v: number) =>
        money ? compactRupiah(v) : v.toLocaleString('id-ID');
    const fmtValue = (v: number) =>
        money ? formatRupiah(v) : v.toLocaleString('id-ID');
    const plotH = height - 24;

    return (
        <div className="relative">
            <div
                role="img"
                aria-label={ariaLabel}
                className="relative ml-12"
                style={{ height }}
            >
                {ticks.map((t) => (
                    <div
                        key={t}
                        aria-hidden
                        className="absolute inset-x-0 border-t border-border"
                        style={{ bottom: 24 + (t / top) * plotH }}
                    >
                        <span className="absolute -top-2 -left-12 w-10 text-right text-[10px] text-muted-foreground tabular-nums">
                            {fmtAxis(t)}
                        </span>
                    </div>
                ))}
                <div className="absolute inset-x-0 top-0 bottom-6 flex items-end">
                    {data.map((d, i) => (
                        <button
                            key={d.label}
                            type="button"
                            onPointerEnter={() => setActive(i)}
                            onPointerLeave={() => setActive(null)}
                            onFocus={() => setActive(i)}
                            onBlur={() => setActive(null)}
                            aria-label={`${d.label}: ${series.map((s) => `${s.label} ${fmtValue(d.values[s.key] ?? 0)}`).join(', ')}`}
                            className={cn(
                                'relative flex h-full flex-1 items-end justify-center gap-0.5 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                active === i && 'bg-muted/60',
                            )}
                        >
                            {series.map((s) => {
                                const v = d.values[s.key] ?? 0;

                                return (
                                    <span
                                        key={s.key}
                                        className={cn(
                                            'w-full max-w-6 rounded-t transition-opacity',
                                            accentClass[s.accent].bar,
                                            active !== null &&
                                                active !== i &&
                                                'opacity-60',
                                        )}
                                        style={{
                                            height: `${Math.max(v > 0 ? 2 : 0, (v / top) * 100)}%`,
                                        }}
                                    />
                                );
                            })}
                        </button>
                    ))}
                </div>
                <div className="absolute inset-x-0 bottom-0 flex h-5">
                    {data.map((d, i) => (
                        <span
                            key={d.label}
                            className={cn(
                                'flex-1 truncate text-center text-[10px] text-muted-foreground',
                                data.length > 12 && i % 2 === 1 && 'invisible',
                            )}
                        >
                            {d.label}
                        </span>
                    ))}
                </div>
            </div>
            {active !== null && (
                <div
                    role="status"
                    className="pointer-events-none absolute top-0 z-10 min-w-40 rounded-lg border border-border bg-popover px-3 py-2 text-xs shadow-md"
                    style={{
                        left: `calc(3rem + ${((active + 0.5) / data.length) * 100}% - ${((active + 0.5) / data.length) * 3}rem)`,
                        transform: `translateX(${active / data.length > 0.6 ? '-100%' : '8px'})`,
                    }}
                >
                    <p className="mb-1 text-muted-foreground">
                        {data[active].label}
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
                                        'h-0.5 w-3 rounded-full',
                                        accentClass[s.accent].bar,
                                    )}
                                />
                                {s.label}
                            </span>
                            <span className="font-semibold text-foreground tabular-nums">
                                {fmtValue(data[active].values[s.key] ?? 0)}
                            </span>
                        </p>
                    ))}
                </div>
            )}
        </div>
    );
}
