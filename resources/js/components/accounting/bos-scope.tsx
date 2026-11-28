import { router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { Accent } from '@/components/app/accent';
import { StatTile } from '@/components/app/stat-tile';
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

/** Dipertahankan untuk halaman lama; isi baru memakai StatTile langsung. */
export function SummaryTile(props: {
    label: string;
    amount: number;
    hint?: string;
    tone?: string;
    icon?: LucideIcon;
    accent?: Accent;
}) {
    return <StatTile {...props} />;
}

export const digits = (v: string) => v.replace(/\D/g, '').slice(0, 11);
