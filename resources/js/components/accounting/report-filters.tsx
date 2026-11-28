import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type Option = { value: string; label: string };
export type BillingFilterProps = {
    filters: {
        unit: number | null;
        classroom: number | null;
        fee_type: number | null;
        search: string;
    } & Record<string, unknown>;
    unitOptions: Option[];
    classroomOptions: Option[];
    feeTypeOptions: Option[];
};

const ALL = 'semua';

/** Membangun query string dari filter, membuang yang kosong. */
export function cleanQuery(
    values: Record<string, unknown>,
): Record<string, string> {
    return Object.fromEntries(
        Object.entries(values)
            .filter(
                ([, v]) =>
                    v !== null && v !== undefined && v !== '' && v !== false,
            )
            .map(([k, v]) => [k, v === true ? '1' : String(v)]),
    );
}

/** Saringan unit, rombel, pos biaya, dan cari siswa untuk laporan tagihan. */
export function BillingFilters({
    url,
    props,
}: {
    url: string;
    props: BillingFilterProps;
}) {
    const { filters, unitOptions, classroomOptions, feeTypeOptions } = props;
    const [search, setSearch] = useState(filters.search);
    const visit = (changes: Record<string, unknown>) =>
        router.get(url, cleanQuery({ ...filters, search, ...changes }), {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    const pick = (
        key: string,
        label: string,
        value: number | null,
        options: Option[],
        width: string,
        extra: Record<string, unknown> = {},
    ) => (
        <Select
            value={value === null ? ALL : String(value)}
            onValueChange={(v) =>
                visit({ [key]: v === ALL ? null : v, ...extra })
            }
        >
            <SelectTrigger className={`w-full ${width}`} aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>Semua {label.toLowerCase()}</SelectItem>
                {options.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {o.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    visit({});
                }}
                className="w-full @3xl:w-64"
            >
                <Input
                    type="search"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Cari siswa atau tagihan"
                    aria-label="Cari siswa atau tagihan"
                />
            </form>
            {pick('unit', 'Unit', filters.unit, unitOptions, '@lg:w-48', {
                classroom: null,
            })}
            {pick(
                'classroom',
                'Rombel',
                filters.classroom,
                classroomOptions,
                '@lg:w-40',
            )}
            {pick(
                'fee_type',
                'Pos biaya',
                filters.fee_type,
                feeTypeOptions,
                '@lg:w-48',
            )}
        </>
    );
}
