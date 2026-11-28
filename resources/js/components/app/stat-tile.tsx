import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Accent } from '@/components/app/accent';
import { accentClass } from '@/components/app/accent';
import { MoneyText } from '@/components/app/money-text';
import { cn } from '@/lib/utils';

type StatTileProps = {
    label: string;
    /** Nominal rupiah; atau pakai `value` untuk angka/teks biasa. */
    amount?: number;
    value?: ReactNode;
    hint?: ReactNode;
    icon?: LucideIcon;
    accent?: Accent;
    /** Kelas warna nilai untuk makna status (mis. `text-destructive` untuk tunggakan). */
    tone?: string;
    className?: string;
};

/**
 * Kartu ringkasan angka. Aksen memberi garis atas tipis dan ikon berwarna; nilai tetap memakai
 * tinta teks (atau warna status lewat `tone`), sehingga warna aksen tidak membawa makna status.
 */
export function StatTile({
    label,
    amount,
    value,
    hint,
    icon: Icon,
    accent,
    tone,
    className,
}: StatTileProps) {
    const a = accent ? accentClass[accent] : null;

    return (
        <div
            className={cn(
                'relative overflow-hidden rounded-xl border border-border bg-card p-4 shadow-xs',
                className,
            )}
        >
            {a && (
                <span
                    aria-hidden
                    className={cn('absolute inset-x-0 top-0 h-1', a.bar)}
                />
            )}
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs text-muted-foreground">{label}</p>
                    {amount !== undefined ? (
                        <MoneyText
                            amount={amount}
                            className={cn(
                                'mt-1 block text-xl font-semibold',
                                tone,
                            )}
                        />
                    ) : (
                        <p
                            className={cn(
                                'mt-1 text-xl font-semibold tabular-nums',
                                tone,
                            )}
                        >
                            {value}
                        </p>
                    )}
                    {hint && (
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            {hint}
                        </p>
                    )}
                </div>
                {Icon && (
                    <span
                        aria-hidden
                        className={cn(
                            'grid size-9 shrink-0 place-items-center rounded-lg',
                            a ? a.chip : 'bg-muted text-muted-foreground',
                        )}
                    >
                        <Icon className="size-4.5" strokeWidth={1.75} />
                    </span>
                )}
            </div>
        </div>
    );
}
