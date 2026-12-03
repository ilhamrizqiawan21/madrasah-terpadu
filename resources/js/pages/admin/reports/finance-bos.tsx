import { Head, router } from '@inertiajs/react';
import { ArrowDownLeft, FileText, Landmark, Target } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import FinanceReportController from '@/actions/App/Http/Controllers/Admin/Accounting/FinanceReportController';
import { SummaryTile } from '@/components/accounting/bos-scope';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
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
import { ProgressBars } from '@/components/charts/progress-bars';
import StaffLayout from '@/layouts/staff-layout';

type Tranche = {
    name: string;
    received_date: string;
    amount: number;
    budget: number;
    spent: number;
};
type Row = {
    unit: string;
    opening: number;
    in: number;
    out: number;
    closing: number;
    budget: number;
    absorption: number | null;
    tranches: Tranche[];
};
type Spj = {
    id: number;
    date: string;
    receipt: string | null;
    unit: string;
    activity: string;
    vendor: string | null;
    description: string;
    amount: number;
};
type Props = {
    rows: Row[];
    year: number;
    unit: number | null;
    unitOptions: { value: string; label: string }[];
    yearOptions: number[];
    spj: Spj[];
    spjFilters: { period: string; search: string };
    spjPeriodOptions: { value: string; label: string }[];
};

export default function FinanceBosReport({
    rows,
    year,
    unit,
    unitOptions,
    yearOptions,
    spj,
    spjFilters,
    spjPeriodOptions,
}: Props) {
    const url = FinanceReportController.bos.url();
    const [search, setSearch] = useState(spjFilters.search);
    const visitSpj = (changes: Record<string, string>) =>
        router.get(
            url,
            {
                year: String(year),
                ...(unit !== null ? { unit: String(unit) } : {}),
                spj_period: spjFilters.period,
                search,
                ...changes,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const spjQuery = new URLSearchParams({
        year: String(year),
        ...(unit !== null ? { unit: String(unit) } : {}),
        spj_period: spjFilters.period,
        search: spjFilters.search,
        export: 'spj',
    }).toString();
    const unitQs = unit !== null ? `&unit=${unit}` : '';
    const sum = (k: 'opening' | 'in' | 'out' | 'closing' | 'budget') =>
        rows.reduce((s, r) => s + r[k], 0);

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                { title: 'Kas BOS', href: url },
            ]}
        >
            <Head title="Laporan Kas BOS" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={Landmark}
                    accent="violet"
                    title="Laporan Kas BOS"
                    description="Penerimaan, pagu RKAS, belanja, dan saldo Dana BOS semua unit untuk satu tahun anggaran."
                    actions={
                        <ExportButtons
                            pdfHref={`${url}?year=${year}${unitQs}&export=pdf`}
                            excelHref={`${url}?year=${year}${unitQs}&export=excel`}
                        />
                    }
                />
                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={String(year)}
                        onValueChange={(v) =>
                            router.get(
                                url,
                                {
                                    year: v,
                                    ...(unit !== null
                                        ? { unit: String(unit) }
                                        : {}),
                                },
                                { replace: true },
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-52"
                            aria-label="Tahun anggaran"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {yearOptions.map((y) => (
                                <SelectItem key={y} value={String(y)}>
                                    Tahun anggaran {y}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={unit !== null ? String(unit) : 'semua'}
                        onValueChange={(v) =>
                            router.get(
                                url,
                                {
                                    year: String(year),
                                    ...(v !== 'semua' ? { unit: v } : {}),
                                },
                                { replace: true },
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-48"
                            aria-label="Unit"
                        >
                            <SelectValue placeholder="Semua unit" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua unit</SelectItem>
                            {unitOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <section className="grid grid-cols-2 gap-3 @3xl:grid-cols-4">
                    <SummaryTile
                        icon={ArrowDownLeft}
                        accent="teal"
                        label="Diterima"
                        amount={sum('in')}
                        tone="text-success"
                    />
                    <SummaryTile
                        icon={Target}
                        accent="violet"
                        label="Pagu RKAS"
                        amount={sum('budget')}
                    />
                    <SummaryTile
                        label="Dibelanjakan"
                        amount={sum('out')}
                        hint={
                            sum('budget') > 0
                                ? `Serapan ${Math.round((sum('out') / sum('budget')) * 100)}%`
                                : undefined
                        }
                    />
                    <SummaryTile
                        icon={Landmark}
                        accent="blue"
                        label="Saldo akhir"
                        amount={sum('closing')}
                    />
                </section>

                {rows.some((r) => r.tranches.length > 0) && (
                    <ChartCard
                        title="Realisasi per termin"
                        description="Belanja dibanding dana cair, semua unit"
                    >
                        <ProgressBars
                            accent="violet"
                            items={rows.flatMap((r) =>
                                r.tranches.map((t) => ({
                                    label: t.name,
                                    sublabel: r.unit,
                                    value: t.spent,
                                    target: t.amount,
                                })),
                            )}
                        />
                    </ChartCard>
                )}

                {rows.length === 0 ? (
                    <EmptyState
                        title="Belum ada Dana BOS"
                        description={`Belum ada dana BOS tercatat untuk tahun anggaran ${year}.`}
                    />
                ) : (
                    rows.map((r) => (
                        <section
                            key={r.unit}
                            className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs"
                        >
                            <div className="flex flex-wrap items-baseline justify-between gap-2 border-b border-border px-4 py-3">
                                <h2 className="font-semibold">{r.unit}</h2>
                                <p className="text-sm text-muted-foreground">
                                    Saldo awal <MoneyText amount={r.opening} />{' '}
                                    · Saldo akhir{' '}
                                    <MoneyText
                                        amount={r.closing}
                                        className="font-semibold text-foreground"
                                    />
                                    {r.absorption !== null &&
                                        ` · Serapan ${r.absorption}%`}
                                </p>
                            </div>
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Termin
                                        </th>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Dana cair
                                        </th>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Pagu RKAS
                                        </th>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Realisasi
                                        </th>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Sisa dana
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {r.tranches.map((t) => (
                                        <tr key={t.name + t.received_date}>
                                            <td className="px-4 py-2 text-left">
                                                {t.name}
                                                <span className="block text-xs text-muted-foreground">
                                                    <DateText
                                                        value={t.received_date}
                                                    />
                                                </span>
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText amount={t.amount} />
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText amount={t.budget} />
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText amount={t.spent} />
                                            </td>
                                            <td className="px-4 py-2 text-right font-medium tabular-nums">
                                                <MoneyText
                                                    amount={t.amount - t.spent}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>
                    ))
                )}

                <section className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">
                            Rincian belanja (SPJ K7)
                        </h2>
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={`${url}?${spjQuery}`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileText
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Cetak format SPJ K7
                            </a>
                        </Button>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Select
                            value={spjFilters.period}
                            onValueChange={(v) => visitSpj({ spj_period: v })}
                        >
                            <SelectTrigger
                                className="w-full @lg:w-44"
                                aria-label="Periode SPJ"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {spjPeriodOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                visitSpj({});
                            }}
                            className="w-full @lg:w-72"
                        >
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari kuitansi, rekanan, uraian"
                                aria-label="Cari kuitansi, rekanan, atau uraian"
                            />
                        </form>
                    </div>
                    {spj.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada belanja BOS pada periode ini.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 text-center font-medium">
                                            Tanggal & kuitansi
                                        </th>
                                        <th className="px-3 py-2 text-center font-medium">
                                            Mata anggaran (RKAS)
                                        </th>
                                        <th className="px-3 py-2 text-center font-medium">
                                            Rekanan & uraian
                                        </th>
                                        <th className="px-3 py-2 text-center font-medium">
                                            Pengeluaran
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {spj.map((r) => (
                                        <tr key={r.id}>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                <DateText value={r.date} />
                                                <span className="block text-xs text-muted-foreground">
                                                    {r.receipt ?? '—'}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-left">
                                                {r.activity}
                                                <span className="block text-xs text-muted-foreground">
                                                    {r.unit}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-left">
                                                {r.vendor ?? '—'}
                                                <span className="block text-xs text-muted-foreground">
                                                    {r.description}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                <MoneyText amount={r.amount} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </StaffLayout>
    );
}

FinanceBosReport.layout = (page: ReactNode) => page;
