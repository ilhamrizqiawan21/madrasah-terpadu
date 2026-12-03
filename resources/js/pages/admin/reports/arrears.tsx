import { AlertTriangle, ReceiptText, Users } from 'lucide-react';
import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import BillingReportController from '@/actions/App/Http/Controllers/Admin/Accounting/BillingReportController';
import type { UnitConsolidation } from '@/components/accounting/unit-consolidation-table';
import { UnitConsolidationTable } from '@/components/accounting/unit-consolidation-table';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import { SummaryTile } from '@/components/accounting/bos-scope';
import type { BillingFilterProps } from '@/components/accounting/report-filters';
import {
    BillingFilters,
    cleanQuery,
} from '@/components/accounting/report-filters';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { Label } from '@/components/ui/label';
import { ChartCard } from '@/components/charts/chart-card';
import { ProgressBars } from '@/components/charts/progress-bars';
import { StatTile } from '@/components/app/stat-tile';
import StaffLayout from '@/layouts/staff-layout';

type Row = {
    id: number;
    student_id: number;
    nis: string;
    name: string;
    classroom: string;
    unit: string;
    description: string;
    fee_type: string;
    due_date: string;
    remaining: number;
};
type Props = BillingFilterProps & {
    rows: Row[];
    unitConsolidation?: UnitConsolidation | null;
    summary: { count: number; students: number; total: number };
    filters: BillingFilterProps['filters'] & { due_until: string };
};

export default function ArrearsReport(props: Props) {
    const { rows, summary, filters } = props;
    const url = BillingReportController.arrears.url();
    const byClass = Object.values(
        rows.reduce<Record<string, { label: string; value: number }>>(
            (acc, r) => {
                const key = `${r.classroom} · ${r.unit}`;
                acc[key] ??= { label: key, value: 0 };
                acc[key].value += r.remaining;

                return acc;
            },
            {},
        ),
    ).sort((a, b) => b.value - a.value);
    const dueUntil = new Date(filters.due_until).getTime();
    const AGES = [
        { label: '0–30 hari', max: 30 },
        { label: '31–60 hari', max: 60 },
        { label: '61–90 hari', max: 90 },
        { label: '> 90 hari', max: Infinity },
    ];
    const byAge = AGES.map((a, i) => ({
        label: a.label,
        value: rows
            .filter((r) => {
                const days =
                    (dueUntil - new Date(r.due_date).getTime()) / 86_400_000;

                return days <= a.max && (i === 0 || days > AGES[i - 1].max);
            })
            .reduce((s, r) => s + r.remaining, 0),
    }));
    const qs = new URLSearchParams(cleanQuery(filters)).toString();

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (r) => (
                <Link
                    href={InvoiceController.studentCard.url(r.student_id)}
                    className="font-medium hover:underline"
                >
                    {r.name}
                    <span className="block text-xs font-normal text-muted-foreground">
                        NIS {r.nis} · {r.classroom} · {r.unit}
                    </span>
                </Link>
            ),
        },
        {
            key: 'invoice',
            label: 'Uraian tagihan',
            render: (r) => (
                <div>
                    {r.description}
                    <span className="block text-xs text-muted-foreground">
                        {r.fee_type}
                    </span>
                </div>
            ),
        },
        {
            key: 'due',
            label: 'Jatuh tempo',
            className: 'whitespace-nowrap',
            render: (r) => <DateText value={r.due_date} />,
        },
        {
            key: 'remaining',
            label: 'Sisa piutang',
            align: 'right',
            render: (r) => (
                <MoneyText amount={r.remaining} className="font-semibold" />
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                { title: 'Tunggakan', href: url },
            ]}
        >
            <Head title="Laporan Tunggakan" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={AlertTriangle}
                    accent="violet"
                    title="Piutang & Tunggakan"
                    description="Tagihan belum lunas yang sudah jatuh tempo, per siswa. Klik nama siswa untuk membuka Kartu SPP-nya."
                    actions={
                        <ExportButtons
                            pdfHref={`${url}?${qs}&export=pdf`}
                            excelHref={`${url}?${qs}&export=excel`}
                        />
                    }
                />
                <div className="flex flex-wrap items-end gap-2">
                    <BillingFilters url={url} props={props} />
                    <div className="grid gap-1">
                        <Label htmlFor="due-until" className="text-xs">
                            Jatuh tempo s.d.
                        </Label>
                        <DateInput
                            id="due-until"
                            value={filters.due_until}
                            onChange={(e) =>
                                e.target.value &&
                                router.get(
                                    url,
                                    cleanQuery({
                                        ...filters,
                                        due_until: e.target.value,
                                    }),
                                    { preserveScroll: true, replace: true },
                                )
                            }
                        />
                    </div>
                </div>
                <UnitConsolidationTable data={props.unitConsolidation} />
                <section className="grid grid-cols-2 gap-3 @3xl:grid-cols-3">
                    <SummaryTile
                        icon={AlertTriangle}
                        accent="orange"
                        label="Total tunggakan"
                        amount={summary.total}
                        tone={
                            summary.total > 0 ? 'text-destructive' : undefined
                        }
                    />
                    <StatTile
                        label="Siswa menunggak"
                        value={summary.students}
                        icon={Users}
                        accent="magenta"
                    />
                    <StatTile
                        label="Tagihan terbuka"
                        value={summary.count}
                        icon={ReceiptText}
                        accent="amber"
                    />
                </section>
                {rows.length > 0 && (
                    <div className="grid gap-4 @3xl:grid-cols-2">
                        <ChartCard
                            title="Tunggakan per rombel"
                            description="Rombel dengan piutang terbesar"
                        >
                            <ProgressBars
                                items={byClass}
                                accent="orange"
                                limit={6}
                            />
                        </ChartCard>
                        <ChartCard
                            title="Umur tunggakan"
                            description="Lama lewat jatuh tempo"
                        >
                            <ProgressBars items={byAge} accent="magenta" />
                        </ChartCard>
                    </div>
                )}

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.id}
                    empty={{
                        title: 'Tidak ada tunggakan',
                        description:
                            'Semua tagihan yang jatuh tempo pada saringan ini sudah lunas.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

ArrearsReport.layout = (page: ReactNode) => page;
