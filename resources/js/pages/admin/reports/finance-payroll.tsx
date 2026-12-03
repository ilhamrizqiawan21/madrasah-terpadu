import { Head, router } from '@inertiajs/react';
import { Coins, MinusCircle, Printer, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import FinanceReportController from '@/actions/App/Http/Controllers/Admin/Accounting/FinanceReportController';
import type { UnitConsolidation } from '@/components/accounting/unit-consolidation-table';
import { UnitConsolidationTable } from '@/components/accounting/unit-consolidation-table';
import PayrollController from '@/actions/App/Http/Controllers/Admin/Accounting/PayrollController';
import { SummaryTile } from '@/components/accounting/bos-scope';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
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

type Month = {
    month: string;
    count: number;
    gross: number;
    deductions: number;
    net: number;
    paid: number;
};
type Staff = {
    name: string;
    position: string | null;
    months: number;
    teaching_hours: number;
    gross: number;
    deductions: number;
    net: number;
};
type MonthSlip = {
    id: number;
    name: string;
    position: string | null;
    base_salary: number;
    allowance: number;
    teaching_pay: number;
    bonus: number;
    late: number;
    deductions: number;
    net: number;
    status: 'draft' | 'paid';
    paid_date: string | null;
};
type Props = {
    months: Month[];
    monthSlips: MonthSlip[];
    staff: Staff[];
    unitConsolidation?: UnitConsolidation | null;
    filters: { year: number; unit: number | null; month: number | null };
    yearOptions: number[];
    unitOptions: { value: string; label: string }[];
};

const ALL = 'semua';

export default function FinancePayrollReport(props: Props) {
    const { months, monthSlips, staff, filters, yearOptions, unitOptions } =
        props;
    const url = FinanceReportController.payroll.url();
    const params = (changes: Record<string, string | null>) =>
        Object.fromEntries(
            Object.entries({
                year: String(filters.year),
                unit: filters.unit === null ? null : String(filters.unit),
                month: filters.month === null ? null : String(filters.month),
                ...changes,
            }).filter(([, v]) => v !== null),
        ) as Record<string, string>;
    const visit = (changes: Record<string, string | null>) =>
        router.get(url, params(changes), { replace: true });
    const qs = new URLSearchParams(params({})).toString();
    const sum = (k: 'gross' | 'deductions' | 'net' | 'paid') =>
        months.reduce((s, m) => s + m[k], 0);
    const th = 'px-4 py-2 text-right font-medium';

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                { title: 'Rekap Penggajian', href: url },
            ]}
        >
            <Head title="Rekap Penggajian" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={Wallet}
                    accent="violet"
                    title="Rekap Penggajian"
                    description="Total gaji per bulan dan per pegawai dalam satu tahun. Slip yang dibatalkan tidak dihitung."
                    actions={
                        <ExportButtons
                            pdfHref={`${url}?${qs}&export=pdf`}
                            excelHref={`${url}?${qs}&export=excel`}
                        />
                    }
                />
                <div className="flex flex-wrap gap-2">
                    <Select
                        value={String(filters.year)}
                        onValueChange={(v) => visit({ year: v })}
                    >
                        <SelectTrigger
                            className="w-full @lg:w-40"
                            aria-label="Tahun"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {yearOptions.map((y) => (
                                <SelectItem key={y} value={String(y)}>
                                    Tahun {y}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={
                            filters.month === null ? ALL : String(filters.month)
                        }
                        onValueChange={(v) =>
                            visit({ month: v === ALL ? null : v })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-44"
                            aria-label="Bulan"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Setahun penuh</SelectItem>
                            {months.map((m, i) => (
                                <SelectItem key={m.month} value={String(i + 1)}>
                                    {m.month}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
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
                        icon={Coins}
                        accent="violet"
                        label="Pendapatan kotor"
                        amount={sum('gross')}
                    />
                    <SummaryTile
                        icon={MinusCircle}
                        accent="orange"
                        label="Potongan"
                        amount={sum('deductions')}
                    />
                    <SummaryTile
                        icon={Wallet}
                        accent="blue"
                        label="Gaji bersih"
                        amount={sum('net')}
                    />
                    <SummaryTile
                        label="Sudah dibayar"
                        amount={sum('paid')}
                        tone="text-success"
                        hint={
                            sum('net') > sum('paid')
                                ? `Belum dibayar ${formatRupiah(sum('net') - sum('paid'))}`
                                : undefined
                        }
                    />
                </section>

                <ChartCard
                    title={`Gaji bersih per bulan · ${filters.year}`}
                    series={[
                        { key: 'net', label: 'Gaji bersih', accent: 'blue' },
                        { key: 'paid', label: 'Sudah dibayar', accent: 'teal' },
                    ]}
                >
                    <ColumnChart
                        data={months.map((m) => ({
                            label: m.month.slice(0, 3),
                            values: { net: m.net, paid: m.paid },
                        }))}
                        series={[
                            {
                                key: 'net',
                                label: 'Gaji bersih',
                                accent: 'blue',
                            },
                            {
                                key: 'paid',
                                label: 'Sudah dibayar',
                                accent: 'teal',
                            },
                        ]}
                        ariaLabel={`Grafik gaji bersih per bulan tahun ${filters.year}`}
                    />
                </ChartCard>

                {filters.month !== null && (
                    <section className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                        <h2 className="border-b border-border px-4 py-3 text-sm font-semibold">
                            Slip bulan {months[filters.month - 1]?.month}{' '}
                            {filters.year}
                        </h2>
                        {monthSlips.length === 0 ? (
                            <p className="px-4 py-3 text-sm text-muted-foreground">
                                Belum ada slip gaji pada bulan ini.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Pegawai
                                        </th>
                                        <th className={th}>Gaji pokok</th>
                                        <th className={th}>Tunjangan</th>
                                        <th className={th}>Terlambat</th>
                                        <th className={th}>Potongan</th>
                                        <th className={th}>Gaji bersih</th>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Status kas
                                        </th>
                                        <th className="px-4 py-2 text-center font-medium">
                                            Slip
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {monthSlips.map((s) => (
                                        <tr key={s.id}>
                                            <td className="px-4 py-2 text-left">
                                                {s.name}
                                                <span className="block text-xs text-muted-foreground">
                                                    {s.position ?? '—'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText
                                                    amount={s.base_salary}
                                                />
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText
                                                    amount={s.allowance}
                                                />
                                            </td>
                                            <td className="px-4 py-2 text-center tabular-nums">
                                                {s.late} hari
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText
                                                    amount={s.deductions}
                                                />
                                            </td>
                                            <td className="px-4 py-2 text-right font-semibold tabular-nums">
                                                <MoneyText amount={s.net} />
                                            </td>
                                            <td className="px-4 py-2 text-center">
                                                <StatusBadge
                                                    variant={
                                                        s.status === 'paid'
                                                            ? 'success'
                                                            : 'warning'
                                                    }
                                                >
                                                    {s.status === 'paid'
                                                        ? 'Dibayar'
                                                        : 'Draf'}
                                                </StatusBadge>
                                            </td>
                                            <td className="px-4 py-2 text-center">
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    asChild
                                                    aria-label={`Cetak slip ${s.name}`}
                                                >
                                                    <a
                                                        href={PayrollController.slipPdf.url(
                                                            s.id,
                                                        )}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        <Printer className="size-4" />
                                                    </a>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </section>
                )}

                <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 text-center font-medium">
                                    Bulan
                                </th>
                                <th className={th}>Slip</th>
                                <th className={th}>Pendapatan</th>
                                <th className={th}>Potongan</th>
                                <th className={th}>Gaji bersih</th>
                                <th className={th}>Dibayar</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {months.map((m) => (
                                <tr
                                    key={m.month}
                                    className={
                                        m.count === 0
                                            ? 'text-muted-foreground'
                                            : undefined
                                    }
                                >
                                    <td className="px-4 py-2">{m.month}</td>
                                    <td className="px-4 py-2 text-center tabular-nums">
                                        {m.count}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={m.gross} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={m.deductions} />
                                    </td>
                                    <td className="px-4 py-2 text-right font-medium tabular-nums">
                                        <MoneyText amount={m.net} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={m.paid} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <section className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                    <h2 className="border-b border-border px-4 py-3 text-sm font-semibold">
                        Per pegawai
                    </h2>
                    {staff.length === 0 ? (
                        <p className="px-4 py-3 text-sm text-muted-foreground">
                            Belum ada slip gaji pada tahun ini.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 text-center font-medium">
                                        Pegawai
                                    </th>
                                    <th className={th}>Bulan</th>
                                    <th className={th}>Total JP</th>
                                    <th className={th}>Pendapatan</th>
                                    <th className={th}>Potongan</th>
                                    <th className={th}>Gaji bersih</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {staff.map((s) => (
                                    <tr key={s.name}>
                                        <td className="px-4 py-2 text-left">
                                            {s.name}
                                            <span className="block text-xs text-muted-foreground">
                                                {s.position ?? '—'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2 text-center tabular-nums">
                                            {s.months}
                                        </td>
                                        <td className="px-4 py-2 text-center tabular-nums">
                                            {s.teaching_hours}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={s.gross} />
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={s.deductions} />
                                        </td>
                                        <td className="px-4 py-2 text-right font-semibold tabular-nums">
                                            <MoneyText amount={s.net} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>
        </StaffLayout>
    );
}

FinancePayrollReport.layout = (page: ReactNode) => page;
