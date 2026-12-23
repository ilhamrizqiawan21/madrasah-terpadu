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

type StatementRow = {
    kind: 'section' | 'line' | 'subtotal' | 'plain' | 'total';
    no: number | null;
    label: string;
    amount: number | null;
};
type Props = {
    monthly: { label: string; values: { in: number; out: number } }[];
    monthlyYear: number;
    rows: StatementRow[];
    periodTitle: string;
    column: string;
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

const ROW_CLASS: Record<StatementRow['kind'], string> = {
    section: 'bg-primary/15 font-semibold text-primary uppercase',
    line: '',
    subtotal: 'bg-primary/5 font-semibold text-primary',
    plain: 'font-semibold',
    total: 'border-b-2 border-primary bg-primary/5 font-semibold text-primary',
};

/** Format laporan keuangan: nol "-", pengeluaran dalam kurung. */
function statementAmount(amount: number): string {
    if (amount === 0) {
        return '-';
    }
    const text = formatRupiah(Math.abs(amount)).replace('Rp ', '');

    return amount < 0 ? `(${text})` : text;
}

function Statement({
    rows,
    periodTitle,
    column,
}: Pick<Props, 'rows' | 'periodTitle' | 'column'>) {
    return (
        <section className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <div className="px-4 py-3 text-center">
                <h2 className="text-sm font-semibold">{periodTitle}</h2>
                <p className="text-xs text-muted-foreground">(Dalam Rupiah)</p>
            </div>
            <table className="w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" className="w-10 px-2 py-2">
                            No
                        </th>
                        <th scope="col" className="px-2 py-2">
                            Keterangan
                        </th>
                        <th scope="col" className="px-3 py-2">
                            {column}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r) => (
                        <tr
                            key={`${r.kind}-${r.no ?? ''}-${r.label}`}
                            className={`border-b border-border ${ROW_CLASS[r.kind]}`}
                        >
                            {r.kind === 'section' ? (
                                <th
                                    scope="rowgroup"
                                    colSpan={3}
                                    className="px-3 py-2 text-left font-semibold"
                                >
                                    {r.label}
                                </th>
                            ) : (
                                <>
                                    <td className="px-2 py-2 text-right align-top text-muted-foreground tabular-nums">
                                        {r.no}
                                    </td>
                                    <td className="px-2 py-2 text-left">
                                        {r.label}
                                    </td>
                                    <td className="px-3 py-2 text-right align-top whitespace-nowrap tabular-nums">
                                        {statementAmount(r.amount ?? 0)}
                                    </td>
                                </>
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );
}

export default function CashflowReport(props: Props) {
    const {
        monthly,
        monthlyYear,
        rows,
        periodTitle,
        column,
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
                    description="Arus kas dari aktivitas operasi, investasi, dan pendanaan, dihitung dari Buku Kas Umum dan jurnal manual."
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
                <section className="grid gap-3 @md:grid-cols-2 @3xl:grid-cols-4">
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

                <Statement
                    rows={rows}
                    periodTitle={periodTitle}
                    column={column}
                />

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
            </div>
        </StaffLayout>
    );
}

CashflowReport.layout = (page: ReactNode) => page;
