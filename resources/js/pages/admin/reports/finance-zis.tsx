import { Head, router } from '@inertiajs/react';
import { FileText, HandHeart } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import FinanceReportController from '@/actions/App/Http/Controllers/Admin/Accounting/FinanceReportController';
import type { UnitConsolidation } from '@/components/accounting/unit-consolidation-table';
import { UnitConsolidationTable } from '@/components/accounting/unit-consolidation-table';
import { DateText } from '@/components/app/date-text';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { PeriodFilter } from '@/components/app/period-filter';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ChartCard } from '@/components/charts/chart-card';
import { ColumnChart } from '@/components/charts/column-chart';
import StaffLayout from '@/layouts/staff-layout';

type Option = { value: string; label: string };
type Category = {
    key: string;
    label: string;
    opening: number;
    in: number;
    out: number;
    closing: number;
};
type Group = { label: string; count: number; amount: number };
type Filters = {
    period: string;
    from: string | null;
    to: string | null;
    unit: number | null;
    category: string | null;
    search: string;
};
type Mutation = {
    id: number;
    date: string;
    kind: 'receipt' | 'distribution';
    category: string;
    party: string;
    party_type: string;
    notes: string | null;
    amount: number;
};
type Props = {
    categories: Category[];
    unitConsolidation?: UnitConsolidation | null;
    recipients: Group[];
    donors: Group[];
    mutations: Mutation[];
    categoryOptions: Option[];
    filters: Filters;
    periodLabel: string;
    periodOptions: Option[];
    unitOptions: Option[];
};

const ALL = 'semua';

export default function FinanceZisReport(props: Props) {
    const {
        categories,
        recipients,
        donors,
        mutations,
        categoryOptions,
        filters,
        periodLabel,
        periodOptions,
        unitOptions,
    } = props;
    const url = FinanceReportController.zis.url();
    const [search, setSearch] = useState(filters.search);
    const params = (changes: Partial<Record<string, string | null>>) =>
        Object.fromEntries(
            Object.entries({
                period: filters.period,
                from: filters.from,
                to: filters.to,
                unit: filters.unit === null ? null : String(filters.unit),
                category: filters.category,
                search,
                ...changes,
            }).filter(([, v]) => v !== null && v !== ''),
        ) as Record<string, string>;
    const visit = (changes: Partial<Record<string, string | null>>) =>
        router.get(url, params(changes), {
            preserveScroll: true,
            replace: true,
        });
    const qs = new URLSearchParams(params({})).toString();
    const total = (k: 'opening' | 'in' | 'out' | 'closing') =>
        categories.reduce((s, c) => s + c[k], 0);

    const groupList = (title: string, items: Group[]) => (
        <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
            <h2 className="text-sm font-semibold">{title}</h2>
            {items.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Belum ada transaksi.
                </p>
            ) : (
                <ul className="mt-2 divide-y divide-border text-sm">
                    {items.map((g) => (
                        <li
                            key={g.label}
                            className="flex justify-between gap-2 py-1.5"
                        >
                            <span>
                                {g.label}
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {g.count} transaksi
                                </span>
                            </span>
                            <MoneyText
                                amount={g.amount}
                                className="font-medium"
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                { title: 'Kas ZIS', href: url },
            ]}
        >
            <Head title="Laporan Kas ZIS" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={HandHeart}
                    accent="violet"
                    title="Laporan Kas ZIS"
                    description="Mutasi dana zakat, infaq, dan shodaqoh per kategori: saldo awal, diterima, disalurkan, dan saldo akhir."
                    actions={
                        <ExportButtons
                            pdfHref={`${url}?${qs}&export=pdf`}
                            excelHref={`${url}?${qs}&export=excel`}
                        />
                    }
                />
                <div className="flex flex-wrap gap-2">
                    <PeriodFilter
                        value={filters}
                        options={periodOptions}
                        onChange={(c) =>
                            visit(
                                c as unknown as Partial<
                                    Record<string, string | null>
                                >,
                            )
                        }
                    />
                    <Select
                        value={
                            filters.unit === null ? ALL : String(filters.unit)
                        }
                        onValueChange={(v) =>
                            visit({ unit: v === ALL ? null : v })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-52"
                            aria-label="Unit"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua unit</SelectItem>
                            {unitOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <UnitConsolidationTable data={props.unitConsolidation} />
                <ChartCard
                    title={`Diterima dan disalurkan per kategori · ${periodLabel}`}
                    series={[
                        { key: 'in', label: 'Diterima', accent: 'teal' },
                        { key: 'out', label: 'Disalurkan', accent: 'magenta' },
                    ]}
                >
                    <ColumnChart
                        height={200}
                        data={categories.map((c) => ({
                            label: c.label,
                            values: { in: c.in, out: c.out },
                        }))}
                        series={[
                            { key: 'in', label: 'Diterima', accent: 'teal' },
                            {
                                key: 'out',
                                label: 'Disalurkan',
                                accent: 'magenta',
                            },
                        ]}
                        ariaLabel="Grafik ZIS diterima dan disalurkan per kategori"
                    />
                </ChartCard>

                <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 text-center font-medium">
                                    Kategori · {periodLabel}
                                </th>
                                <th className="px-4 py-2 text-center font-medium">
                                    Saldo awal
                                </th>
                                <th className="px-4 py-2 text-center font-medium">
                                    Diterima
                                </th>
                                <th className="px-4 py-2 text-center font-medium">
                                    Disalurkan
                                </th>
                                <th className="px-4 py-2 text-center font-medium">
                                    Saldo akhir
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {categories.map((c) => (
                                <tr key={c.key}>
                                    <td className="px-4 py-2 text-left font-medium">
                                        {c.label}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={c.opening} />
                                    </td>
                                    <td className="px-4 py-2 text-right text-success tabular-nums">
                                        <MoneyText amount={c.in} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={c.out} />
                                    </td>
                                    <td className="px-4 py-2 text-right font-semibold tabular-nums">
                                        <MoneyText amount={c.closing} />
                                    </td>
                                </tr>
                            ))}
                            <tr className="bg-muted/30 font-semibold">
                                <td className="px-4 py-2">Jumlah</td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    <MoneyText amount={total('opening')} />
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    <MoneyText amount={total('in')} />
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    <MoneyText amount={total('out')} />
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    <MoneyText amount={total('closing')} />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div className="grid gap-4 @3xl:grid-cols-2">
                    {groupList('Penerimaan per asal dana', donors)}
                    {groupList('Penyaluran per golongan penerima', recipients)}
                </div>

                <section className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">Mutasi ZIS</h2>
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={`${url}?${qs}&export=mutasi`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileText
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Cetak mutasi ZIS
                            </a>
                        </Button>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Select
                            value={filters.category ?? ALL}
                            onValueChange={(v) =>
                                visit({ category: v === ALL ? null : v })
                            }
                        >
                            <SelectTrigger
                                className="w-full @lg:w-48"
                                aria-label="Kategori ZIS"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    Semua kategori
                                </SelectItem>
                                {categoryOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                visit({});
                            }}
                            className="w-full @lg:w-72"
                        >
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari muzakki / mustahik"
                                aria-label="Cari muzakki atau mustahik"
                            />
                        </form>
                    </div>
                    {mutations.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada mutasi pada periode ini.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {mutations.map((m) => (
                                <li
                                    key={m.id}
                                    className="flex flex-wrap items-center gap-3 py-2"
                                >
                                    <span className="w-24 text-muted-foreground">
                                        <DateText value={m.date} />
                                    </span>
                                    <span className="min-w-48 flex-1">
                                        {m.party}
                                        <span className="block text-xs text-muted-foreground">
                                            {m.party_type} · {m.category}
                                            {m.notes && ` · ${m.notes}`}
                                        </span>
                                    </span>
                                    <MoneyText
                                        amount={m.amount}
                                        className={
                                            m.kind === 'receipt'
                                                ? 'font-semibold text-success'
                                                : 'font-semibold'
                                        }
                                    />
                                    <span className="w-20 text-right text-xs text-muted-foreground">
                                        {m.kind === 'receipt'
                                            ? 'Diterima'
                                            : 'Disalurkan'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </StaffLayout>
    );
}

FinanceZisReport.layout = (page: ReactNode) => page;
