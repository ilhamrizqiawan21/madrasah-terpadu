import { router } from '@inertiajs/react';
import { MoneyText } from '@/components/app/money-text';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type BosScopeProps = {
    filters: { unit: number; year: number };
    unitOptions: { value: string; label: string }[];
    yearOptions: number[];
    balance: number;
};

export type BoxOption = { value: string; label: string };

/** Pemilih unit + tahun anggaran yang dipakai bersama tiga halaman BOS, plus saldo Dana BOS saat ini. */
export function BosScope({
    url,
    scope,
    extra = {},
}: {
    url: string;
    scope: BosScopeProps;
    extra?: Record<string, string>;
}) {
    const visit = (changes: Record<string, string>) =>
        router.get(
            url,
            {
                unit: String(scope.filters.unit),
                year: String(scope.filters.year),
                ...extra,
                ...changes,
            },
            { preserveScroll: true, replace: true },
        );

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Select
                value={String(scope.filters.unit)}
                onValueChange={(v) => visit({ unit: v, tranche: '' })}
            >
                <SelectTrigger className="w-full @lg:w-56" aria-label="Unit">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {scope.unitOptions.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <Select
                value={String(scope.filters.year)}
                onValueChange={(v) => visit({ year: v, tranche: '' })}
            >
                <SelectTrigger
                    className="w-full @lg:w-52"
                    aria-label="Tahun anggaran"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {scope.yearOptions.map((y) => (
                        <SelectItem key={y} value={String(y)}>
                            Tahun anggaran {y}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <p className="text-sm text-muted-foreground @lg:ml-auto">
                Saldo Dana BOS saat ini{' '}
                <MoneyText
                    amount={scope.balance}
                    className="font-semibold text-foreground"
                />
            </p>
        </div>
    );
}

export function SummaryTile({
    label,
    amount,
    hint,
    tone,
}: {
    label: string;
    amount: number;
    hint?: string;
    tone?: string;
}) {
    return (
        <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
            <p className="text-xs text-muted-foreground">{label}</p>
            <MoneyText
                amount={amount}
                className={`mt-1 block text-xl font-semibold ${tone ?? ''}`}
            />
            {hint && (
                <p className="mt-0.5 text-xs text-muted-foreground">{hint}</p>
            )}
        </div>
    );
}

export const digits = (v: string) => v.replace(/\D/g, '').slice(0, 11);
