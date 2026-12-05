import { formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';

export type PpdbBillLine = { label: string; amount: number };

export function PpdbBillLines({
    lines,
    className,
}: {
    lines?: PpdbBillLine[];
    className?: string;
}) {
    if (!lines || lines.length < 2) return null;

    return (
        <dl
            className={cn(
                'space-y-1 text-left text-xs text-muted-foreground',
                className,
            )}
        >
            {lines.map(({ label, amount }) => (
                <div
                    key={label}
                    className="flex flex-wrap items-baseline justify-between gap-x-3"
                >
                    <dt>{label}</dt>
                    <dd className="tabular-nums">{formatRupiah(amount)}</dd>
                </div>
            ))}
        </dl>
    );
}
