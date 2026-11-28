import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import BillingReportController from '@/actions/App/Http/Controllers/Admin/Accounting/BillingReportController';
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
    summary: { count: number; students: number; total: number };
    filters: BillingFilterProps['filters'] & { due_until: string };
};

export default function ArrearsReport(props: Props) {
    const { rows, summary, filters } = props;
    const url = BillingReportController.arrears.url();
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
                <section className="grid grid-cols-2 gap-3 @3xl:grid-cols-3">
                    <SummaryTile
                        label="Total tunggakan"
                        amount={summary.total}
                        tone={
                            summary.total > 0 ? 'text-destructive' : undefined
                        }
                    />
                    <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
                        <p className="text-xs text-muted-foreground">
                            Siswa menunggak
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {summary.students}
                        </p>
                    </div>
                    <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
                        <p className="text-xs text-muted-foreground">
                            Tagihan terbuka
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {summary.count}
                        </p>
                    </div>
                </section>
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
