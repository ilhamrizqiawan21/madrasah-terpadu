import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    History,
} from 'lucide-react';
import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import BillingReportController from '@/actions/App/Http/Controllers/Admin/Accounting/BillingReportController';
import type { UnitConsolidation } from '@/components/accounting/unit-consolidation-table';
import { UnitConsolidationTable } from '@/components/accounting/unit-consolidation-table';
import { SummaryTile } from '@/components/accounting/bos-scope';
import type { Option } from '@/components/accounting/report-filters';
import { cleanQuery } from '@/components/accounting/report-filters';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { PeriodFilter } from '@/components/app/period-filter';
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
import { formatRupiah } from '@/lib/format';

type Line = { account: string; amount: number };
type Props = {
    monthly: { label: string; values: { in: number; out: number } }[];
    monthlyYear: number;
    inflows: Line[];
    outflows: Line[];
    unitConsolidation?: UnitConsolidation | null;
    summary: { opening: number; in: number; out: number; closing: number };
    filters: {
        period: string;
        from: string | null;
        to: string | null;
        unit: number | null;
    };
    periodLabel: string;
    periodOptions: Option[];
    unitOptions: Option[];
};

const ALL = 'semua';

function Section({
    title,
    lines,
    total,
    totalLabel,
}: {
    title: string;
    lines: Line[];
    total: number;
    totalLabel: string;
}) {
    return (
        <section className="rounded-xl border border-border bg-card shadow-xs">
            <h2 className="border-b border-border px-4 py-3 text-sm font-semibold">
                {title}
            </h2>
            {lines.length === 0 ? (
                <p className="px-4 py-3 text-sm text-muted-foreground">
                    Tidak ada catatan pada periode ini.
                </p>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {lines.map((l) => (
                        <li
                            key={l.account}
                            className="flex justify-between gap-2 px-4 py-2"
                        >
                            <span>{l.account}</span>
                            <MoneyText amount={l.amount} />
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex justify-between gap-2 border-t border-border bg-muted/30 px-4 py-2 text-sm font-semibold">
                <span>{totalLabel}</span>
                <MoneyText amount={total} />
            </div>
        </section>
    );
}

export default function CashflowReport(props: Props) {
    const {
        monthly,
        monthlyYear,
        inflows,
        outflows,
        summary,
        filters,
        periodLabel,
        periodOptions,
        unitOptions,
    } = props;
    const url = BillingReportController.cashflow.url();
    const visit = (changes: Record<string, unknown>) =>
        router.get(url, cleanQuery({ ...filters, ...changes }), {
            preserveScroll: true,
            replace: true,
        });
    const qs = new URLSearchParams(cleanQuery(filters)).toString();
    const net = summary.in - summary.out;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                { title: 'Arus Kas', href: url },
            ]}
        >
            <Head title="Laporan Arus Kas" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={ArrowLeftRight}
                    accent="violet"
                    title="Laporan Arus Kas"
                    description="Kas masuk dan keluar per pos akun dari Buku Kas Umum dan jurnal manual, beserta saldo awal dan akhir periode."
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
                        onChange={(c) => visit(c)}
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
                <section className="grid grid-cols-2 gap-3 @3xl:grid-cols-4">
                    <SummaryTile
                        icon={History}
                        accent="magenta"
                        label="Saldo awal"
                        amount={summary.opening}
                        hint={periodLabel}
                    />
                    <SummaryTile
                        icon={ArrowDownLeft}
                        accent="teal"
                        label="Kas masuk"
                        amount={summary.in}
                        tone="text-success"
                    />
                    <SummaryTile
                        icon={ArrowUpRight}
                        accent="orange"
                        label="Kas keluar"
                        amount={summary.out}
                    />
                    <SummaryTile
                        label="Saldo akhir"
                        amount={summary.closing}
                        hint={`${net >= 0 ? 'Surplus' : 'Defisit'} bersih ${formatRupiah(Math.abs(net))}`}
                    />
                </section>

                <ChartCard
                    title={`Kas masuk dan keluar per bulan · ${monthlyYear}`}
                    series={[
                        { key: 'in', label: 'Kas masuk', accent: 'teal' },
                        { key: 'out', label: 'Kas keluar', accent: 'orange' },
                    ]}
                >
                    <ColumnChart
                        data={monthly}
                        series={[
                            { key: 'in', label: 'Kas masuk', accent: 'teal' },
                            {
                                key: 'out',
                                label: 'Kas keluar',
                                accent: 'orange',
                            },
                        ]}
                        ariaLabel={`Grafik kas masuk dan keluar per bulan tahun ${monthlyYear}`}
                    />
                </ChartCard>

                <div className="grid gap-4 @3xl:grid-cols-2">
                    <Section
                        title="I. Arus kas masuk"
                        lines={inflows}
                        total={summary.in}
                        totalLabel="Total penerimaan kas"
                    />
                    <Section
                        title="II. Arus kas keluar"
                        lines={outflows}
                        total={summary.out}
                        totalLabel="Total pengeluaran kas"
                    />
                </div>
            </div>
        </StaffLayout>
    );
}

CashflowReport.layout = (page: ReactNode) => page;
