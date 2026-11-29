import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DateInput } from '@/components/app/date-input';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Option = { value: string; label: string };

type Props = {
    url: string;
    unit: number;
    unitOptions: Option[];
    /** Nilai filter lain yang ikut terkirim, mis. akun. */
    extra?: Record<string, string | number | null>;
    from?: string;
    to?: string;
    asOf?: string;
    onChange: (values: { from?: string; to?: string; asOf?: string }) => void;
    children?: ReactNode;
};

/** Baris filter bersama halaman pembukuan: unit + rentang tanggal (atau per tanggal) + Terapkan. */
export function LedgerFilter({
    url,
    unit,
    unitOptions,
    extra = {},
    from,
    to,
    asOf,
    onChange,
    children,
}: Props) {
    const apply = (changes: Record<string, string | number | null>) => {
        const params = Object.fromEntries(
            Object.entries({
                unit,
                ...extra,
                from,
                to,
                as_of: asOf,
                ...changes,
            }).filter(([, v]) => v !== null && v !== undefined && v !== ''),
        );
        router.get(url, params, { preserveScroll: true, replace: true });
    };

    return (
        <div className="flex flex-wrap items-end gap-2">
            <Select
                value={String(unit)}
                onValueChange={(v) => apply({ unit: v, account: null })}
            >
                <SelectTrigger className="w-full @lg:w-56" aria-label="Unit">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {unitOptions.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {asOf !== undefined ? (
                <DateInput
                    aria-label="Per tanggal"
                    className="w-40"
                    value={asOf}
                    onChange={(e) => onChange({ asOf: e.target.value })}
                />
            ) : (
                <>
                    <DateInput
                        aria-label="Dari tanggal"
                        className="w-40"
                        value={from ?? ''}
                        onChange={(e) => onChange({ from: e.target.value })}
                    />
                    <DateInput
                        aria-label="Sampai tanggal"
                        className="w-40"
                        value={to ?? ''}
                        onChange={(e) => onChange({ to: e.target.value })}
                    />
                </>
            )}
            {children}
            <Button type="button" onClick={() => apply({})}>
                Terapkan
            </Button>
        </div>
    );
}
