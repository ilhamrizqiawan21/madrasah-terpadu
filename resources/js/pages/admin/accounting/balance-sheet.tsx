import { Head } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
import { useState } from 'react';
import LedgerReportController from '@/actions/App/Http/Controllers/Admin/Accounting/LedgerReportController';
import { LedgerFilter } from '@/components/accounting/ledger-filter';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import StaffLayout from '@/layouts/staff-layout';

type Option = { value: string; label: string };
type Line = { code: string; name: string; amount: number };
type Props = {
    filters: { unit: number; as_of: string };
    unitOptions: Option[];
    report: {
        assets: Line[];
        liabilities: Line[];
        equity: Line[];
        total_assets: number;
        total_liabilities: number;
        total_equity: number;
        earnings: number;
        difference: number;
    };
};

function Group({
    title,
    lines,
    extra,
    total,
    totalLabel,
}: {
    title: string;
    lines: Line[];
    extra?: Line[];
    total: number;
    totalLabel: string;
}) {
    const all = [...lines, ...(extra ?? [])];

    return (
        <section className="rounded-xl border border-border bg-card shadow-xs">
            <h2 className="border-b border-border px-4 py-3 text-sm font-semibold">
                {title}
            </h2>
            {all.length === 0 ? (
                <p className="px-4 py-3 text-sm text-muted-foreground">
                    Belum ada saldo.
                </p>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {all.map((l) => (
                        <li
                            key={`${l.code}-${l.name}`}
                            className="flex justify-between gap-2 px-4 py-2"
                        >
                            <span>
                                {l.code && (
                                    <span className="mr-2 text-muted-foreground tabular-nums">
                                        {l.code}
                                    </span>
                                )}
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

export default function BalanceSheet({ filters, unitOptions, report }: Props) {
    const [asOf, setAsOf] = useState(filters.as_of);
    const url = LedgerReportController.balanceSheet.url();
    const balanced = report.difference === 0;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                { title: 'Neraca', href: url },
            ]}
        >
            <Head title="Neraca" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={Landmark}
                    accent="blue"
                    title="Neraca (Posisi Keuangan)"
                    description="Aset, kewajiban, dan ekuitas per tanggal terpilih. Laba berjalan adalah seluruh pendapatan dikurangi beban sampai tanggal itu."
                    actions={<ExportButtons current />}
                />
                <LedgerFilter
                    url={url}
                    unit={filters.unit}
                    unitOptions={unitOptions}
                    asOf={asOf}
                    onChange={(c) => setAsOf(c.asOf ?? asOf)}
                />
                <div className="grid gap-4 @3xl:grid-cols-2">
                    <Group
                        title="Aset"
                        lines={report.assets}
                        total={report.total_assets}
                        totalLabel="Total aset"
                    />
                    <div className="space-y-4">
                        <Group
                            title="Kewajiban"
                            lines={report.liabilities}
                            total={report.total_liabilities}
                            totalLabel="Total kewajiban"
                        />
                        <Group
                            title="Ekuitas"
                            lines={report.equity}
                            extra={[
                                {
                                    code: '',
                                    name: 'Laba (rugi) berjalan',
                                    amount: report.earnings,
                                },
                            ]}
                            total={report.total_equity}
                            totalLabel="Total ekuitas"
                        />
                    </div>
                </div>
                <div className="rounded-xl border border-border bg-card px-4 py-3 text-sm shadow-xs">
                    <div className="flex justify-between gap-2">
                        <span>Total aset</span>
                        <MoneyText amount={report.total_assets} />
                    </div>
                    <div className="flex justify-between gap-2">
                        <span>Total kewajiban + ekuitas</span>
                        <MoneyText
                            amount={
                                report.total_liabilities + report.total_equity
                            }
                        />
                    </div>
                    <p
                        className={
                            balanced
                                ? 'mt-1 text-muted-foreground'
                                : 'mt-1 text-destructive'
                        }
                    >
                        {balanced
                            ? 'Seimbang: aset sama dengan kewajiban + ekuitas.'
                            : 'Tidak seimbang. Periksa jurnal manual.'}
                    </p>
                </div>
            </div>
        </StaffLayout>
    );
}
