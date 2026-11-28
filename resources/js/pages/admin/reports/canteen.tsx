import {
    ArrowDownLeft,
    ShoppingBag,
    Ticket,
    Utensils,
    Wallet,
} from 'lucide-react';
import { StatTile } from '@/components/app/stat-tile';
import { ChartCard } from '@/components/charts/chart-card';
import { LineChart } from '@/components/charts/line-chart';
import { ProgressBars } from '@/components/charts/progress-bars';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import CanteenReportController from '@/actions/App/Http/Controllers/Admin/CanteenReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type CashierRow = {
    cashier_id: number;
    cashier_name: string;
    tx_count: number;
    total: number;
    paid_from_wallet: number;
    paid_from_vouchers: number;
};

type Props = {
    summary: {
        sales_total: number;
        sales_wallet: number;
        sales_voucher: number;
        tx_count: number;
        topup_cash: number;
        topup_online: number;
        floating_balance: number;
    };
    byCashier: CashierRow[];
    daily: { date: string; value: number }[];
    topMenus: { label: string; value: number }[];
    units: { code: string; name: string }[];
    filters: { unit: string; from: string; to: string };
};

export default function CanteenReportIndex({
    summary,
    byCashier,
    daily,
    topMenus,
    units,
    filters,
}: Props) {
    const [fromDate, setFromDate] = useState(filters.from);
    const [toDate, setToDate] = useState(filters.to);
    const [loading, setLoading] = useState(false);

    function buildQuery(next: Partial<Props['filters']>) {
        return {
            unit: next.unit ?? filters.unit,
            from: next.from ?? fromDate,
            to: next.to ?? toDate,
        };
    }

    function applyFilters(next: Partial<Props['filters']>) {
        router.get(CanteenReportController.index(), buildQuery(next), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    const queryParams = buildQuery({});
    const pdfHref = CanteenReportController.exportPdf.url({
        query: queryParams,
    });
    const excelHref = CanteenReportController.exportExcel.url({
        query: queryParams,
    });

    const columns: DataTableColumn<CashierRow>[] = [
        {
            key: 'cashier_name',
            label: 'Kasir',
            render: (row) => (
                <span className="font-medium">{row.cashier_name}</span>
            ),
        },
        {
            key: 'tx_count',
            label: 'Transaksi',
            align: 'right',
            render: (row) => row.tx_count,
        },
        {
            key: 'total',
            label: 'Total belanja',
            align: 'right',
            render: (row) => (
                <span className="font-semibold">
                    <MoneyText amount={row.total} />
                </span>
            ),
        },
        {
            key: 'paid_from_wallet',
            label: 'Dari dompet',
            align: 'right',
            render: (row) => <MoneyText amount={row.paid_from_wallet} />,
        },
        {
            key: 'paid_from_vouchers',
            label: 'Subsidi voucher',
            align: 'right',
            render: (row) => (
                <span className="text-primary">
                    <MoneyText amount={row.paid_from_vouchers} />
                </span>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Laporan kantin',
                    href: CanteenReportController.index(),
                },
            ]}
        >
            <Head title="Laporan kantin" />

            <div className="space-y-6">
                <PageHeader
                    icon={Utensils}
                    accent="violet"
                    title="Laporan kantin & dompet siswa"
                    description="Penjualan harian per kasir, top-up per metode, saldo mengendap, dan pemakaian voucher."
                    actions={
                        <ExportButtons
                            pdfHref={pdfHref}
                            excelHref={excelHref}
                        />
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <Select
                        value={filters.unit}
                        onValueChange={(value) => applyFilters({ unit: value })}
                    >
                        <SelectTrigger className="w-48">
                            <SelectValue placeholder="Pilih unit" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua unit</SelectItem>
                            {units.map((u) => (
                                <SelectItem key={u.code} value={u.code}>
                                    {u.code} — {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <div className="flex items-center gap-2">
                        <DateInput
                            value={fromDate}
                            onChange={(e) => setFromDate(e.target.value)}
                            className="w-40"
                        />
                        <span className="text-xs text-muted-foreground">
                            s.d.
                        </span>
                        <DateInput
                            value={toDate}
                            onChange={(e) => setToDate(e.target.value)}
                            className="w-40"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => applyFilters({})}
                        >
                            Terapkan
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatTile
                        label={`Total penjualan (${summary.tx_count} transaksi)`}
                        amount={summary.sales_total}
                        hint={
                            <>
                                Dompet:{' '}
                                <MoneyText amount={summary.sales_wallet} />
                            </>
                        }
                        icon={ShoppingBag}
                        accent="orange"
                    />
                    <StatTile
                        label="Subsidi voucher sekolah"
                        amount={summary.sales_voucher}
                        hint="Terpisah dari uang wali"
                        icon={Ticket}
                        accent="violet"
                    />
                    <StatTile
                        label="Top-up masuk"
                        amount={summary.topup_cash + summary.topup_online}
                        hint={
                            <>
                                Tunai: <MoneyText amount={summary.topup_cash} />{' '}
                                · Online:{' '}
                                <MoneyText amount={summary.topup_online} />
                            </>
                        }
                        icon={ArrowDownLeft}
                        accent="teal"
                    />
                    <StatTile
                        label="Saldo mengendap siswa"
                        amount={summary.floating_balance}
                        hint="Akumulasi dompet aktif"
                        icon={Wallet}
                        accent="blue"
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-5">
                    <ChartCard
                        title="Omzet harian"
                        description="Total belanja kantin per hari"
                        className="lg:col-span-3"
                    >
                        <LineChart
                            points={daily}
                            accent="orange"
                            valueLabel="Omzet"
                            ariaLabel="Grafik omzet kantin harian"
                        />
                    </ChartCard>
                    <ChartCard
                        title="Menu terlaris"
                        description="Berdasarkan nilai penjualan"
                        className="lg:col-span-2"
                    >
                        <ProgressBars
                            items={topMenus}
                            accent="orange"
                            emptyText="Belum ada penjualan menu pada periode ini."
                        />
                    </ChartCard>
                </div>

                <DataTable
                    columns={columns}
                    data={byCashier}
                    rowKey={(row) => row.cashier_id}
                    loading={loading}
                    empty={{
                        title: 'Belum ada penjualan kantin',
                        description:
                            'Tidak ada transaksi selesai pada rentang tanggal dan unit ini.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}
