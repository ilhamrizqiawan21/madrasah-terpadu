import { Head } from '@inertiajs/react';
import { TrendingUp } from 'lucide-react';
import { useState } from 'react';
import LedgerReportController from '@/actions/App/Http/Controllers/Admin/Accounting/LedgerReportController';
import { LedgerFilter } from '@/components/accounting/ledger-filter';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import StaffLayout from '@/layouts/staff-layout';

type Option = { value: string; label: string };
type Line = { code: string; name: string; amount: number };
type Props = {
    filters: { unit: number; from: string; to: string };
    unitOptions: Option[];
    report: {
        income: Line[];
        expense: Line[];
        total_income: number;
        total_expense: number;
        net: number;
    };
};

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
                            key={l.code}
                            className="flex justify-between gap-2 px-4 py-2"
                        >
                            <span>
                                <span className="mr-2 text-muted-foreground tabular-nums">
                                    {l.code}
                                </span>
                                {l.name}
                            </span>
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

export default function ProfitLoss({ filters, unitOptions, report }: Props) {
    const [range, setRange] = useState({ from: filters.from, to: filters.to });
    const url = LedgerReportController.profitLoss.url();

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                { title: 'Laporan Penghasilan Komprehensif', href: url },
            ]}
        >
            <Head title="Laporan Penghasilan Komprehensif" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={TrendingUp}
                    accent="teal"
                    title="Laporan Penghasilan Komprehensif"
                    description="Pendapatan dikurangi beban pada periode terpilih, dihitung dari Buku Kas Umum dan jurnal manual berdasarkan akun pembukuan tiap pos."
                    actions={<ExportButtons current />}
                />
                <LedgerFilter
                    url={url}
                    unit={filters.unit}
                    unitOptions={unitOptions}
                    from={range.from}
                    to={range.to}
                    onChange={(c) => setRange((r) => ({ ...r, ...c }))}
                />
                <div className="grid gap-3 @lg:grid-cols-3">
                    <StatTile
                        label="Total pendapatan"
                        amount={report.total_income}
                        accent="teal"
                    />
                    <StatTile
                        label="Total beban"
                        amount={report.total_expense}
                        accent="orange"
                    />
                    <StatTile
                        label={report.net >= 0 ? 'Laba bersih' : 'Rugi bersih'}
                        amount={report.net}
                        accent="blue"
                        tone={report.net < 0 ? 'text-destructive' : undefined}
                    />
                </div>
                <div className="grid gap-4 @3xl:grid-cols-2">
                    <Section
                        title="Pendapatan"
                        lines={report.income}
                        total={report.total_income}
                        totalLabel="Total pendapatan"
                    />
                    <Section
                        title="Beban"
                        lines={report.expense}
                        total={report.total_expense}
                        totalLabel="Total beban"
                    />
                </div>
            </div>
        </StaffLayout>
    );
}
