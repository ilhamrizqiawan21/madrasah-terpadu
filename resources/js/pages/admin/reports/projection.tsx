import { History, Hourglass, Target, TrendingUp } from 'lucide-react';
import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import BillingReportController from '@/actions/App/Http/Controllers/Admin/Accounting/BillingReportController';
import type { UnitConsolidation } from '@/components/accounting/unit-consolidation-table';
import { UnitConsolidationTable } from '@/components/accounting/unit-consolidation-table';
import { SummaryTile } from '@/components/accounting/bos-scope';
import type {
    BillingFilterProps,
    Option,
} from '@/components/accounting/report-filters';
import {
    BillingFilters,
    cleanQuery,
} from '@/components/accounting/report-filters';
import { EmptyState } from '@/components/app/empty-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { PeriodFilter } from '@/components/app/period-filter';
import { Button } from '@/components/ui/button';
import { ChartCard } from '@/components/charts/chart-card';
import { ProgressBars } from '@/components/charts/progress-bars';
import StaffLayout from '@/layouts/staff-layout';

type Row = {
    fee_type: string;
    category: string;
    students: number;
    arrears: number;
    current: number;
    target: number;
    paid: number;
    remaining: number;
    achievement: number | null;
};
type Props = BillingFilterProps & {
    rows: Row[];
    unitConsolidation?: UnitConsolidation | null;
    filters: BillingFilterProps['filters'] & {
        period: string;
        from: string | null;
        to: string | null;
        with_arrears: boolean;
    };
    periodLabel: string;
    periodOptions: Option[];
};

export default function ProjectionReport(props: Props) {
    const { rows, filters, periodLabel, periodOptions } = props;
    const url = BillingReportController.projection.url();
    const visit = (changes: Record<string, unknown>) =>
        router.get(url, cleanQuery({ ...filters, ...changes }), {
            preserveScroll: true,
            replace: true,
        });
    const qs = new URLSearchParams(cleanQuery(filters)).toString();
    const sum = (k: 'arrears' | 'current' | 'target' | 'paid' | 'remaining') =>
        rows.reduce((s, r) => s + r[k], 0);
    const th = 'px-4 py-2 text-right font-medium';

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                { title: 'Proyeksi Pemasukan', href: url },
            ]}
        >
            <Head title="Proyeksi Pemasukan" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={TrendingUp}
                    accent="violet"
                    title="Potensi & Realisasi Pemasukan"
                    description="Target pemasukan dari tagihan yang jatuh tempo pada periode ini dibandingkan dengan yang sudah dibayar, per pos biaya."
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
                    <BillingFilters url={url} props={props} />
                </div>
                <div className="inline-flex rounded-lg border border-border p-0.5">
                    <Button
                        type="button"
                        size="sm"
                        variant={filters.with_arrears ? 'ghost' : 'secondary'}
                        onClick={() => visit({ with_arrears: false })}
                    >
                        Murni tagihan periode ini
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant={filters.with_arrears ? 'secondary' : 'ghost'}
                        onClick={() => visit({ with_arrears: true })}
                    >
                        + Sisa cicilan & tunggakan lalu
                    </Button>
                </div>

                <UnitConsolidationTable data={props.unitConsolidation} />
                <section className="grid grid-cols-2 gap-3 @3xl:grid-cols-4">
                    <SummaryTile
                        icon={Target}
                        accent="violet"
                        label="Total target"
                        amount={sum('target')}
                        hint={periodLabel}
                    />
                    <SummaryTile
                        label="Realisasi"
                        amount={sum('paid')}
                        tone="text-success"
                        hint={
                            sum('target') > 0
                                ? `Capaian ${Math.round((sum('paid') / sum('target')) * 100)}%`
                                : undefined
                        }
                    />
                    <SummaryTile
                        icon={Hourglass}
                        accent="amber"
                        label="Sisa piutang"
                        amount={sum('remaining')}
                    />
                    <SummaryTile
                        icon={History}
                        accent="magenta"
                        label="Tunggakan lalu"
                        amount={sum('arrears')}
                    />
                </section>

                {rows.length > 0 && (
                    <ChartCard
                        title="Capaian per pos biaya"
                        description="Realisasi dibanding total target"
                    >
                        <ProgressBars
                            accent="teal"
                            items={rows.map((r) => ({
                                label: r.fee_type,
                                sublabel: `${r.students} siswa`,
                                value: r.paid,
                                target: r.target,
                            }))}
                        />
                    </ChartCard>
                )}

                {rows.length === 0 ? (
                    <EmptyState
                        title="Belum ada tagihan"
                        description="Tidak ada tagihan yang jatuh tempo pada periode dan saringan ini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 text-center font-medium">
                                        Pos biaya
                                    </th>
                                    <th className={th}>Siswa</th>
                                    <th className={th}>Tunggakan lalu</th>
                                    <th className={th}>Tagihan berjalan</th>
                                    <th className={th}>Total target</th>
                                    <th className={th}>Realisasi</th>
                                    <th className={th}>Sisa piutang</th>
                                    <th className={th}>Capaian</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {rows.map((r) => (
                                    <tr key={r.fee_type}>
                                        <td className="px-4 py-2 font-medium">
                                            {r.fee_type}
                                        </td>
                                        <td className="px-4 py-2 text-center tabular-nums">
                                            {r.students}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={r.arrears} />
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={r.current} />
                                        </td>
                                        <td className="px-4 py-2 text-right font-medium tabular-nums">
                                            <MoneyText amount={r.target} />
                                        </td>
                                        <td className="px-4 py-2 text-right text-success tabular-nums">
                                            <MoneyText amount={r.paid} />
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={r.remaining} />
                                        </td>
                                        <td className="px-4 py-2 text-center tabular-nums">
                                            {r.achievement === null
                                                ? '—'
                                                : `${r.achievement}%`}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}

ProjectionReport.layout = (page: ReactNode) => page;
