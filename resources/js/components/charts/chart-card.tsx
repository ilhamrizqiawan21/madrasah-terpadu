import type { ReactNode } from 'react';
import type { Accent } from '@/components/app/accent';
import { accentClass } from '@/components/app/accent';
import { cn } from '@/lib/utils';

export type Series = { key: string; label: string; accent: Accent };

/** Bingkai grafik: judul, keterangan, legenda (≥ 2 seri), dan isi. */
export function ChartCard({
    title,
    description,
    series,
    legendShape = 'rect',
    children,
    className,
}: {
    title: string;
    description?: string;
    series?: Series[];
    legendShape?: 'rect' | 'line';
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'rounded-xl border border-border bg-card p-4 shadow-xs',
                className,
            )}
        >
            <div className="mb-3 flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                <div>
                    <h2 className="text-sm font-semibold">{title}</h2>
                    {description && (
                        <p className="text-xs text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {series && series.length > 1 && (
                    <ul className="flex flex-wrap gap-3 text-xs text-muted-foreground">
                        {series.map((s) => (
                            <li
                                key={s.key}
                                className="flex items-center gap-1.5"
                            >
                                <span
                                    aria-hidden
                                    className={cn(
                                        legendShape === 'line'
                                            ? 'h-0.5 w-3 rounded-full'
                                            : 'size-2.5 rounded-sm',
                                        accentClass[s.accent].bar,
                                    )}
                                />
                                {s.label}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {children}
        </section>
    );
}
