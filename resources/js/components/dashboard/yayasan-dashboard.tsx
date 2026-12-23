import { Link, router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ArrowDownToLine,
    ArrowRight,
    ArrowUpFromLine,
    BedDouble,
    HandCoins,
    Landmark,
    MessageCircle,
    Package,
    ReceiptText,
    Scale,
    UserPlus,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import DashboardController from '@/actions/App/Http/Controllers/Admin/DashboardController';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import WalletController from '@/actions/App/Http/Controllers/Admin/WalletController';
import type { Accent } from '@/components/app/accent';
import { accentClass } from '@/components/app/accent';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { ColumnChart } from '@/components/charts/column-chart';
import { MoneyText } from '@/components/app/money-text';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatNumber, formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';

export type YayasanDashboardData = {
    filters: {
        unit: string;
        period: string;
        from: string | null;
        to: string;
        units: { code: string; name: string }[];
        periods: { value: string; label: string }[];
    };
    modules: { billing: boolean; wallet: boolean };
    services: { key: string; label: string; status: string; tone: string }[];
    cash_in: { total: number; invoices: number; topups: number; count: number };
    receivables: {
        total: number;
        overdue: number;
        due_in_period: number;
        paid_in_period: number;
        collection_rate: number | null;
    } | null;
    trend: { month: number; invoices: number; topups: number }[];
    composition: { label: string; amount: number }[];
    wallet_flow: { period: number; all_time: number; balance: number } | null;
    units: { code: string; name: string; students: number; cash_in: number }[];
    attendance:
        | {
              code: string;
              present: number;
              late: number;
              excused: number;
              absent: number;
          }[]
        | null;
    top_arrears: {
        invoice_id: number;
        description: string;
        student_id: number;
        student_name: string;
        unit_code: string;
        remaining: number;
        due_date: string;
        whatsapp: string | null;
    }[];
    recent_cash: {
        key: string;
        kind: string;
        title: string;
        detail: string;
        amount: number;
        at: string;
    }[];
    pending_modules: {
        key: string;
        label: string;
        detail: string;
        href: string | null;
    }[];
    ledger: {
        in: {
            total: number;
            invoices: number;
            ppdb: number;
            wallet: number;
            bos: number;
            zis: number;
            loan: number;
            equity: number;
            asset: number;
            other: number;
        };
        out: {
            total: number;
            operational: number;
            payroll: number;
            bos: number;
            zis: number;
            asset: number;
            receivable: number;
            debt: number;
            equity: number;
        };
        transfer_total: number;
        surplus: number;
        receivables: number;
        balance: number;
        avg_monthly_out: number;
        runway_months: number | null;
        has_entries: boolean;
        cash_boxes: {
            id: number;
            unit_id: number;
            unit_code: string;
            unit_name: string;
            kind: string;
            name: string;
            is_active: boolean;
            opening: number;
            in: number;
            out: number;
            transfer_in: number;
            transfer_out: number;
            balance: number;
        }[];
        by_unit: {
            unit_id: number;
            code: string;
            name: string;
            in: number;
            out: number;
            transfer: number;
            surplus: number;
            receivables: number;
            balance: number;
        }[];
    };
    cash_trend: { month: number; in: number; out: number }[];
    composition_extra: { label: string; amount: number }[];
    module_stats: {
        bos: { received: number; spent: number; balance: number; year: number };
        zis: { received: number; distributed: number; balance: number };
        ppdb: {
            year: string | null;
            applicants: number;
            paid: number;
            passed: number;
            converted: number;
            quota: number;
        };
        dormitory: { occupied: number; capacity: number };
        assets: {
            total: number;
            damaged: number;
            books: number;
            on_loan: number;
            overdue: number;
        };
    };
};

const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
];

// Komposisi kas masuk tidak memakai oranye (chart-2): oranye berarti kas keluar di grafik dan kartu.
const SEGMENT_COLORS = [
    'bg-chart-1',
    'bg-chart-3',
    'bg-chart-4',
    'bg-chart-6',
    'bg-chart-5',
];

function toneVariant(tone: string): StatusBadgeVariant {
    if (tone === 'success' || tone === 'warning') {
        return tone;
    }

    return 'muted';
}

export function YayasanDashboard({ data }: { data: YayasanDashboardData }) {
    const { filters } = data;
    const pending = (key: string) =>
        data.pending_modules.find((m) => m.key === key);
    const href = (key: string) => pending(key)?.href ?? null;
    const { ledger, module_stats: stats } = data;
    const nonZero = (rows: [string, number][]) =>
        rows.filter(([, amount]) => amount !== 0);

    return (
        <section aria-labelledby="yayasan-title" className="space-y-4">
            <FilterBar data={data} />

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                <KpiCard
                    icon={ArrowDownToLine}
                    accent="teal"
                    label="Kas masuk"
                    value={<MoneyText amount={ledger.in.total} />}
                    rows={nonZero([
                        ['Tagihan siswa', ledger.in.invoices],
                        ['Formulir PPDB', ledger.in.ppdb],
                        ['Isi saldo kantin', ledger.in.wallet],
                        ['Dana BOS', ledger.in.bos],
                        ['Zakat & infak', ledger.in.zis],
                        ['Pinjaman diterima', ledger.in.loan],
                        ['Modal & saldo awal', ledger.in.equity],
                        ['Pelunasan piutang & aset', ledger.in.asset],
                        ['Pemasukan lain', ledger.in.other],
                    ])}
                    footer={
                        ledger.transfer_total > 0 ? (
                            <p className="text-xs text-muted-foreground">
                                Mutasi antar rekening:{' '}
                                <span className="font-medium text-foreground tabular-nums">
                                    {formatRupiah(ledger.transfer_total)}
                                </span>
                            </p>
                        ) : undefined
                    }
                />
                <KpiCard
                    icon={ArrowUpFromLine}
                    accent="orange"
                    label="Kas keluar"
                    value={<MoneyText amount={ledger.out.total} />}
                    rows={nonZero([
                        ['Biaya operasional', ledger.out.operational],
                        ['Gaji pegawai', ledger.out.payroll],
                        ['Belanja BOS (K-7)', ledger.out.bos],
                        ['Penyaluran ZIS', ledger.out.zis],
                        ['Pembelian aset', ledger.out.asset],
                        ['Piutang diberikan', ledger.out.receivable],
                        ['Pembayaran hutang', ledger.out.debt],
                        ['Penarikan modal', ledger.out.equity],
                    ])}
                    footer={
                        href('cash_out') && (
                            <Link
                                href={href('cash_out') ?? ''}
                                className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                            >
                                Buku Kas Umum
                                <ArrowRight className="size-3" />
                            </Link>
                        )
                    }
                />
                <KpiCard
                    icon={Scale}
                    accent="blue"
                    tone={ledger.surplus < 0 ? 'text-destructive' : undefined}
                    label={
                        ledger.surplus >= 0
                            ? 'Surplus kas periode'
                            : 'Defisit kas periode'
                    }
                    value={<MoneyText amount={ledger.surplus} />}
                    rows={[['Sisa kas riil kumulatif', ledger.balance]]}
                    footer={
                        <p className="text-xs text-muted-foreground">
                            Ketahanan kas:{' '}
                            <span className="font-semibold text-foreground tabular-nums">
                                {ledger.runway_months === null
                                    ? '—'
                                    : `${formatNumber(ledger.runway_months)} bulan operasional`}
                            </span>
                            <span className="block">
                                Rata-rata keluar{' '}
                                {formatRupiah(ledger.avg_monthly_out)}/bulan (3
                                bulan terakhir)
                            </span>
                        </p>
                    }
                />
                {data.receivables ? (
                    <KpiCard
                        icon={ReceiptText}
                        accent="amber"
                        label="Total piutang siswa"
                        value={<MoneyText amount={data.receivables.total} />}
                        rows={[
                            ['Menunggak', data.receivables.overdue],
                            [
                                'Jatuh tempo periode ini',
                                data.receivables.due_in_period,
                            ],
                        ]}
                        footer={
                            <div className="flex items-center justify-between gap-2 text-xs">
                                <span className="text-muted-foreground">
                                    Capaian tagihan periode:{' '}
                                    <span className="font-semibold text-foreground tabular-nums">
                                        {data.receivables.collection_rate ===
                                        null
                                            ? '—'
                                            : `${formatNumber(data.receivables.collection_rate)}%`}
                                    </span>
                                </span>
                                <Link
                                    href={InvoiceController.index.url()}
                                    className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                >
                                    Tunggakan
                                    <ArrowRight className="size-3" />
                                </Link>
                            </div>
                        }
                    />
                ) : (
                    <KpiCard
                        icon={ReceiptText}
                        accent="amber"
                        label="Total piutang siswa"
                        value={<MoneyText amount={ledger.receivables} />}
                        rows={[]}
                    />
                )}
                <KpiCard
                    icon={Landmark}
                    accent="violet"
                    tone={ledger.balance < 0 ? 'text-destructive' : undefined}
                    label="Total saldo kas & bank"
                    value={<MoneyText amount={ledger.balance} />}
                    rows={nonZero([
                        [
                            'Kas tunai',
                            ledger.cash_boxes
                                .filter((b) => b.kind === 'cash')
                                .reduce((s, b) => s + b.balance, 0),
                        ],
                        [
                            'Bank & gateway',
                            ledger.cash_boxes
                                .filter((b) => b.kind !== 'cash')
                                .reduce((s, b) => s + b.balance, 0),
                        ],
                    ])}
                    footer={
                        <p className="text-xs text-muted-foreground">
                            {ledger.cash_boxes.length} rekening aktif/tercatat
                        </p>
                    }
                />
            </div>

            {ledger.cash_boxes.length > 0 && (
                <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-2.5">
                        <div>
                            <h3 className="text-sm font-semibold">
                                Rincian saldo per rekening
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                Kas masuk/keluar operasional dan mutasi antar
                                rekening ditampilkan terpisah.
                            </p>
                        </div>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[600px] text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 text-left font-medium">
                                        Unit
                                    </th>
                                    <th className="px-4 py-2 text-left font-medium">
                                        Rekening
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Masuk
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Keluar
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Mutasi bersih
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Saldo akhir
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {ledger.cash_boxes.map((b) => {
                                    const netTransfer =
                                        b.transfer_in - b.transfer_out;

                                    return (
                                        <tr key={b.id}>
                                            <td className="px-4 py-2 font-medium">
                                                {b.unit_code}
                                            </td>
                                            <td className="px-4 py-2">
                                                <span>{b.name}</span>
                                                {!b.is_active && (
                                                    <span className="ml-1.5 text-xs text-muted-foreground">
                                                        (nonaktif)
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText amount={b.in} />
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                <MoneyText amount={b.out} />
                                            </td>
                                            <td className="px-4 py-2 text-right text-muted-foreground tabular-nums">
                                                {netTransfer === 0 ? (
                                                    '—'
                                                ) : (
                                                    <MoneyText
                                                        amount={netTransfer}
                                                    />
                                                )}
                                            </td>
                                            <td className="px-4 py-2 text-right font-semibold tabular-nums">
                                                <MoneyText amount={b.balance} />
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {ledger.by_unit.length > 1 && (
                <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                    <div className="border-b border-border px-4 py-2.5">
                        <h3 className="text-sm font-semibold">
                            Ringkasan keuangan per jenjang (Konsolidasi)
                        </h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 text-left font-medium">
                                        Unit
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Kas masuk
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Kas keluar
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Mutasi
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Surplus
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Piutang siswa
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Total saldo
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {ledger.by_unit.map((u) => (
                                    <tr key={u.unit_id}>
                                        <td className="px-4 py-2 font-medium">
                                            {u.code} — {u.name}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={u.in} />
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={u.out} />
                                        </td>
                                        <td className="px-4 py-2 text-right text-muted-foreground tabular-nums">
                                            {u.transfer === 0 ? (
                                                '—'
                                            ) : (
                                                <MoneyText
                                                    amount={u.transfer}
                                                />
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={u.surplus} />
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <MoneyText amount={u.receivables} />
                                        </td>
                                        <td className="px-4 py-2 text-right font-semibold tabular-nums">
                                            <MoneyText amount={u.balance} />
                                        </td>
                                    </tr>
                                ))}
                                <tr className="bg-muted/30 font-semibold">
                                    <td className="px-4 py-2">
                                        Total (Konsolidasi)
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={ledger.in.total} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={ledger.out.total} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText
                                            amount={ledger.transfer_total}
                                        />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={ledger.surplus} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText
                                            amount={ledger.receivables}
                                        />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        <MoneyText amount={ledger.balance} />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <ModuleCard
                    title={`Dana BOS ${stats.bos.year}`}
                    icon={Landmark}
                    href={href('bos')}
                    value={formatRupiah(stats.bos.balance)}
                    valueLabel="Saldo kas BOS"
                    rows={[
                        ['Dana masuk', formatRupiah(stats.bos.received)],
                        ['Realisasi belanja', formatRupiah(stats.bos.spent)],
                    ]}
                />
                <ModuleCard
                    title="Kas ZIS"
                    icon={HandCoins}
                    href={href('zis')}
                    value={formatRupiah(stats.zis.balance)}
                    valueLabel="Saldo belum disalurkan"
                    rows={[
                        ['Diterima', formatRupiah(stats.zis.received)],
                        ['Disalurkan', formatRupiah(stats.zis.distributed)],
                    ]}
                />
                <ModuleCard
                    title={`PPDB ${stats.ppdb.year ?? ''}`.trim()}
                    icon={UserPlus}
                    href={href('ppdb')}
                    value={`${formatNumber(stats.ppdb.applicants)} pendaftar`}
                    valueLabel={`Kuota ${formatNumber(stats.ppdb.quota)} kursi`}
                    rows={[
                        ['Lunas formulir', formatNumber(stats.ppdb.paid)],
                        ['Lulus seleksi', formatNumber(stats.ppdb.passed)],
                        ['Jadi siswa', formatNumber(stats.ppdb.converted)],
                    ]}
                />
                <ModuleCard
                    title="Hunian asrama"
                    icon={BedDouble}
                    href={href('dormitory')}
                    value={`${formatNumber(stats.dormitory.occupied)} / ${formatNumber(stats.dormitory.capacity)}`}
                    valueLabel="Santri menghuni / kapasitas ranjang"
                    progress={
                        stats.dormitory.capacity > 0
                            ? stats.dormitory.occupied /
                              stats.dormitory.capacity
                            : null
                    }
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Panel
                    title="Kas masuk vs keluar per bulan"
                    subtitle={`Tahun ${filters.to.slice(0, 4)}`}
                    className="lg:col-span-2"
                >
                    {ledger.has_entries ? (
                        <ColumnChart
                            ariaLabel="Kas masuk dan keluar per bulan"
                            money
                            data={data.cash_trend.map((m) => ({
                                label: MONTHS[m.month - 1],
                                values: { in: m.in, out: m.out },
                            }))}
                            series={[
                                {
                                    key: 'in',
                                    label: 'Kas masuk',
                                    accent: 'teal',
                                },
                                {
                                    key: 'out',
                                    label: 'Kas keluar',
                                    accent: 'orange',
                                },
                            ]}
                        />
                    ) : (
                        <TrendChart trend={data.trend} />
                    )}
                    {ledger.has_entries && (
                        <div className="mt-3 flex gap-4">
                            <Legend color="bg-chart-1" label="Kas masuk" />
                            <Legend color="bg-chart-2" label="Kas keluar" />
                        </div>
                    )}
                </Panel>
                <Panel title="Komposisi kas masuk" subtitle="Periode terpilih">
                    <Composition
                        items={[...data.composition, ...data.composition_extra]}
                    />
                </Panel>
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Panel
                    title="Dompet siswa & kas lain"
                    subtitle="Aliran dana lainnya"
                >
                    <ul className="space-y-2 text-sm">
                        {data.wallet_flow ? (
                            <>
                                <FlowRow
                                    label="Isi saldo kantin (periode)"
                                    hint={`Sejak awal: ${formatRupiah(data.wallet_flow.all_time)}`}
                                    amount={data.wallet_flow.period}
                                    href={WalletController.index.url()}
                                />
                                <FlowRow
                                    label="Saldo dompet mengendap"
                                    hint="Total saldo semua siswa saat ini"
                                    amount={data.wallet_flow.balance}
                                />
                            </>
                        ) : (
                            <FlowRow
                                label="Isi saldo kantin"
                                hint="Modul kantin belum dinyalakan"
                                amount={null}
                            />
                        )}
                        <FlowRow
                            label="Pemasukan lain (hibah, sewa, dll.)"
                            hint="Periode terpilih"
                            amount={ledger.in.other}
                        />
                        <FlowRow
                            label="Rata-rata pengeluaran bulanan"
                            hint="3 bulan terakhir"
                            amount={ledger.avg_monthly_out}
                        />
                    </ul>
                </Panel>
                <Panel
                    title="Perbandingan unit"
                    subtitle="Siswa aktif & penerimaan tagihan periode"
                    className="lg:col-span-2"
                >
                    <UnitComparison units={data.units} />
                </Panel>
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Panel
                    title="Presensi gerbang hari ini"
                    subtitle="Per unit"
                    className="lg:col-span-2"
                >
                    {data.attendance ? (
                        <AttendanceByUnit rows={data.attendance} />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Modul presensi belum dinyalakan.
                        </p>
                    )}
                </Panel>
                <ModuleCard
                    title="Aset & perpustakaan"
                    icon={Package}
                    href={href('assets')}
                    value={`${formatNumber(stats.assets.total)} aset`}
                    valueLabel={`${formatNumber(stats.assets.damaged)} perlu servis atau rusak`}
                    rows={[
                        ['Koleksi buku', formatNumber(stats.assets.books)],
                        ['Sedang dipinjam', formatNumber(stats.assets.on_loan)],
                        [
                            'Terlambat kembali',
                            formatNumber(stats.assets.overdue),
                        ],
                    ]}
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Panel
                    title="5 piutang tertinggi"
                    action={
                        <Link
                            href={InvoiceController.index.url()}
                            className="text-xs font-medium text-primary hover:underline"
                        >
                            Semua tagihan
                        </Link>
                    }
                >
                    <TopArrears
                        rows={data.top_arrears}
                        billingOn={data.modules.billing}
                    />
                </Panel>
                <Panel title="Transaksi kas masuk terbaru">
                    <RecentCash rows={data.recent_cash} />
                </Panel>
            </div>
        </section>
    );
}

function FilterBar({ data }: { data: YayasanDashboardData }) {
    const { filters } = data;
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to);

    const visit = (next: Record<string, string | undefined>) => {
        const query = {
            unit: filters.unit === 'all' ? undefined : filters.unit,
            periode:
                filters.period === 'bulan_ini' ? undefined : filters.period,
            ...next,
        };

        router.get(
            DashboardController.url({ query }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    return (
        <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
            <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div className="space-y-1">
                    <h2 id="yayasan-title" className="text-base font-semibold">
                        Dasbor Yayasan
                    </h2>
                    <div className="flex flex-wrap gap-1.5">
                        {data.services.map((service) => (
                            <StatusBadge
                                key={service.key}
                                variant={toneVariant(service.tone)}
                            >
                                {service.label}: {service.status}
                            </StatusBadge>
                        ))}
                    </div>
                </div>

                <div className="flex flex-wrap items-end gap-3">
                    <div className="space-y-1.5">
                        <Label htmlFor="yayasan-unit">Unit</Label>
                        <Select
                            value={filters.unit}
                            onValueChange={(value) =>
                                visit({
                                    unit: value === 'all' ? undefined : value,
                                })
                            }
                        >
                            <SelectTrigger id="yayasan-unit" className="w-44">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Semua unit</SelectItem>
                                {filters.units.map((unit) => (
                                    <SelectItem
                                        key={unit.code}
                                        value={unit.code}
                                    >
                                        {unit.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="yayasan-period">Periode</Label>
                        <Select
                            value={filters.period}
                            onValueChange={(value) =>
                                value === 'rentang'
                                    ? visit({
                                          periode: value,
                                          dari: from || undefined,
                                          sampai: to,
                                      })
                                    : visit({ periode: value })
                            }
                        >
                            <SelectTrigger id="yayasan-period" className="w-44">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {filters.periods.map((period) => (
                                    <SelectItem
                                        key={period.value}
                                        value={period.value}
                                    >
                                        {period.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    {filters.period === 'rentang' && (
                        <form
                            className="flex flex-wrap items-end gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                visit({
                                    periode: 'rentang',
                                    dari: from,
                                    sampai: to,
                                });
                            }}
                        >
                            <div className="space-y-1.5">
                                <Label htmlFor="yayasan-from">Dari</Label>
                                <DateInput
                                    id="yayasan-from"
                                    value={from}
                                    onChange={(e) => setFrom(e.target.value)}
                                    className="w-36"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="yayasan-to">Sampai</Label>
                                <DateInput
                                    id="yayasan-to"
                                    value={to}
                                    onChange={(e) => setTo(e.target.value)}
                                    className="w-36"
                                />
                            </div>
                            <Button type="submit" variant="outline">
                                Terapkan
                            </Button>
                        </form>
                    )}
                </div>
            </div>
        </div>
    );
}

function Panel({
    title,
    subtitle,
    action,
    className,
    children,
}: {
    title: string;
    subtitle?: string;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'rounded-xl border border-border bg-card p-4 shadow-xs',
                className,
            )}
        >
            <div className="mb-3 flex items-start justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold">{title}</h3>
                    {subtitle && (
                        <p className="text-xs text-muted-foreground">
                            {subtitle}
                        </p>
                    )}
                </div>
                {action}
            </div>
            {children}
        </div>
    );
}

function KpiCard({
    label,
    value,
    rows,
    footer,
    icon: Icon,
    accent,
    tone,
}: {
    label: string;
    value: ReactNode;
    rows: [string, number][];
    footer?: ReactNode;
    icon: LucideIcon;
    /** Warna arus uang, sama dengan seri grafik (masuk teal, keluar oranye, dst.). */
    accent: Accent;
    /** Warna status nilai (mis. defisit). */
    tone?: string;
}) {
    return (
        <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 shadow-xs">
            <div className="flex items-center gap-2.5">
                <span
                    className={cn(
                        'flex size-8 shrink-0 items-center justify-center rounded-lg',
                        accentClass[accent].chip,
                    )}
                    aria-hidden
                >
                    <Icon className="size-4" strokeWidth={1.75} />
                </span>
                <p className="text-sm text-muted-foreground">{label}</p>
            </div>
            <p className={cn('text-2xl font-semibold tabular-nums', tone)}>
                {value}
            </p>
            <dl className="space-y-1 text-xs">
                {rows.map(([name, amount]) => (
                    <div key={name} className="flex justify-between gap-2">
                        <dt className="text-muted-foreground">{name}</dt>
                        <dd>
                            <MoneyText amount={amount} />
                        </dd>
                    </div>
                ))}
            </dl>
            {footer && (
                <div className="mt-auto border-t border-border pt-2">
                    {footer}
                </div>
            )}
        </div>
    );
}

function ModuleCard({
    title,
    icon: Icon,
    href,
    value,
    valueLabel,
    rows = [],
    progress = null,
}: {
    title: string;
    icon: LucideIcon;
    href: string | null;
    value: string;
    valueLabel: string;
    rows?: [string, string][];
    progress?: number | null;
}) {
    const body = (
        <>
            <div className="flex items-center gap-2.5">
                <span
                    className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground"
                    aria-hidden
                >
                    <Icon className="size-4" strokeWidth={1.75} />
                </span>
                <p className="flex-1 text-sm font-semibold">{title}</p>
                {href && (
                    <ArrowRight className="size-4 text-muted-foreground" />
                )}
            </div>
            <div>
                <p className="text-xl font-semibold tabular-nums">{value}</p>
                <p className="text-xs text-muted-foreground">{valueLabel}</p>
            </div>
            {progress !== null && (
                <div
                    className="h-2 overflow-hidden rounded-full bg-muted"
                    role="img"
                    aria-label={`Terisi ${Math.round(progress * 100)}%`}
                >
                    <div
                        className="h-full rounded-full bg-primary"
                        style={{ width: `${Math.min(100, progress * 100)}%` }}
                    />
                </div>
            )}
            {rows.length > 0 && (
                <dl className="space-y-1 text-xs">
                    {rows.map(([name, v]) => (
                        <div key={name} className="flex justify-between gap-2">
                            <dt className="text-muted-foreground">{name}</dt>
                            <dd className="tabular-nums">{v}</dd>
                        </div>
                    ))}
                </dl>
            )}
        </>
    );
    const cls =
        'flex flex-col gap-3 rounded-xl border border-border bg-card p-4 shadow-xs';

    return href ? (
        <Link
            href={href}
            className={`${cls} transition-colors hover:border-primary/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none`}
        >
            {body}
        </Link>
    ) : (
        <div className={cls}>{body}</div>
    );
}

function TrendChart({ trend }: { trend: YayasanDashboardData['trend'] }) {
    const max = Math.max(1, ...trend.map((m) => m.invoices + m.topups));
    const hasData = trend.some((m) => m.invoices + m.topups > 0);

    return (
        <div className="space-y-3">
            <div
                role="img"
                aria-label="Grafik kas masuk per bulan"
                className="flex h-44 items-end gap-1.5"
            >
                {trend.map((m) => {
                    const total = m.invoices + m.topups;

                    return (
                        <div
                            key={m.month}
                            className="flex h-full flex-1 flex-col items-center justify-end gap-1"
                            title={`${MONTHS[m.month - 1]}: ${formatRupiah(total)}`}
                        >
                            <div
                                className="flex w-full flex-col justify-end overflow-hidden rounded-t-sm"
                                style={{ height: `${(total / max) * 100}%` }}
                            >
                                <div
                                    className="bg-chart-3"
                                    style={{
                                        height:
                                            total > 0
                                                ? `${(m.topups / total) * 100}%`
                                                : 0,
                                    }}
                                />
                                <div
                                    className="bg-chart-1"
                                    style={{
                                        height:
                                            total > 0
                                                ? `${(m.invoices / total) * 100}%`
                                                : 0,
                                    }}
                                />
                            </div>
                            <span className="text-xs text-muted-foreground">
                                {MONTHS[m.month - 1]}
                            </span>
                        </div>
                    );
                })}
            </div>
            <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                <Legend color="bg-chart-1" label="Tagihan siswa" />
                <Legend color="bg-chart-3" label="Isi saldo kantin" />
                {!hasData && <span>Belum ada kas masuk tahun ini.</span>}
            </div>
        </div>
    );
}

function Legend({ color, label }: { color: string; label: string }) {
    return (
        <span className="inline-flex items-center gap-1.5">
            <span aria-hidden className={cn('size-2.5 rounded-sm', color)} />
            {label}
        </span>
    );
}

function Composition({
    items,
}: {
    items: YayasanDashboardData['composition'];
}) {
    const total = items.reduce((sum, i) => sum + i.amount, 0);

    if (total === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Belum ada kas masuk pada periode ini.
            </p>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex h-3 overflow-hidden rounded-full bg-muted">
                {items.map((item, index) => (
                    <div
                        key={item.label}
                        className={
                            SEGMENT_COLORS[index % SEGMENT_COLORS.length]
                        }
                        style={{ width: `${(item.amount / total) * 100}%` }}
                    />
                ))}
            </div>
            <ul className="space-y-1.5 text-sm">
                {items.map((item, index) => (
                    <li
                        key={item.label}
                        className="flex items-center justify-between gap-2"
                    >
                        <Legend
                            color={
                                SEGMENT_COLORS[index % SEGMENT_COLORS.length]
                            }
                            label={item.label}
                        />
                        <span className="text-right tabular-nums">
                            <MoneyText amount={item.amount} />{' '}
                            <span className="text-xs text-muted-foreground">
                                {Math.round((item.amount / total) * 100)}%
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function FlowRow({
    label,
    hint,
    amount,
    href,
}: {
    label: string;
    hint: string;
    amount: number | null;
    href?: string;
}) {
    const content = (
        <>
            <div>
                <p className="font-medium">{label}</p>
                <p className="text-xs text-muted-foreground">{hint}</p>
            </div>
            {amount === null ? (
                <span className="text-muted-foreground">—</span>
            ) : (
                <MoneyText amount={amount} className="font-semibold" />
            )}
        </>
    );

    return (
        <li>
            {href ? (
                <Link
                    href={href}
                    className="flex items-center justify-between gap-3 rounded-lg border border-border p-3 transition-colors hover:bg-muted/50"
                >
                    {content}
                </Link>
            ) : (
                <div className="flex items-center justify-between gap-3 rounded-lg border border-border p-3">
                    {content}
                </div>
            )}
        </li>
    );
}

function UnitComparison({ units }: { units: YayasanDashboardData['units'] }) {
    if (units.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Belum ada unit aktif.
            </p>
        );
    }

    const maxStudents = Math.max(1, ...units.map((u) => u.students));
    const maxCash = Math.max(1, ...units.map((u) => u.cash_in));

    return (
        <ul className="space-y-3">
            {units.map((unit) => (
                <li key={unit.code} className="space-y-1.5">
                    <div className="flex justify-between gap-2 text-sm">
                        <span className="font-medium">{unit.name}</span>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {formatNumber(unit.students)} siswa ·{' '}
                            {formatRupiah(unit.cash_in)}
                        </span>
                    </div>
                    <Bar
                        value={unit.students}
                        max={maxStudents}
                        color="bg-chart-6"
                        label="Siswa aktif"
                    />
                    <Bar
                        value={unit.cash_in}
                        max={maxCash}
                        color="bg-chart-1"
                        label="Penerimaan tagihan"
                    />
                </li>
            ))}
            <li className="flex gap-4 pt-1 text-xs text-muted-foreground">
                <Legend color="bg-chart-6" label="Siswa aktif" />
                <Legend color="bg-chart-1" label="Penerimaan tagihan" />
            </li>
        </ul>
    );
}

function Bar({
    value,
    max,
    color,
    label,
}: {
    value: number;
    max: number;
    color: string;
    label: string;
}) {
    return (
        <div
            className="h-2 overflow-hidden rounded-full bg-muted"
            role="meter"
            aria-label={label}
            aria-valuenow={value}
            aria-valuemin={0}
            aria-valuemax={max}
        >
            <div
                className={cn('h-full rounded-full', color)}
                style={{ width: `${(value / max) * 100}%` }}
            />
        </div>
    );
}

function AttendanceByUnit({
    rows,
}: {
    rows: NonNullable<YayasanDashboardData['attendance']>;
}) {
    const segments = [
        { key: 'present', label: 'Hadir tepat', color: 'bg-chart-2' },
        { key: 'late', label: 'Terlambat', color: 'bg-chart-4' },
        { key: 'excused', label: 'Izin/sakit', color: 'bg-chart-1' },
        { key: 'absent', label: 'Alpa', color: 'bg-chart-5' },
    ] as const;
    const anyData = rows.some(
        (r) => r.present + r.late + r.excused + r.absent > 0,
    );

    return (
        <div className="space-y-3">
            {rows.map((row) => {
                const total = row.present + row.late + row.excused + row.absent;

                return (
                    <div
                        key={row.code}
                        className="grid grid-cols-[3rem_1fr_auto] items-center gap-3 text-sm"
                    >
                        <span className="font-medium">{row.code}</span>
                        <div className="flex h-3 overflow-hidden rounded-full bg-muted">
                            {segments.map((s) => (
                                <div
                                    key={s.key}
                                    className={s.color}
                                    style={{
                                        width:
                                            total > 0
                                                ? `${(row[s.key] / total) * 100}%`
                                                : 0,
                                    }}
                                />
                            ))}
                        </div>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {formatNumber(total)} tercatat
                        </span>
                    </div>
                );
            })}
            <div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
                {segments.map((s) => (
                    <Legend key={s.key} color={s.color} label={s.label} />
                ))}
                {!anyData && <span>Belum ada scan hari ini.</span>}
            </div>
        </div>
    );
}

function TopArrears({
    rows,
    billingOn,
}: {
    rows: YayasanDashboardData['top_arrears'];
    billingOn: boolean;
}) {
    if (!billingOn) {
        return (
            <p className="text-sm text-muted-foreground">
                Modul tagihan belum dinyalakan.
            </p>
        );
    }

    if (rows.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Tidak ada tagihan terbuka.
            </p>
        );
    }

    return (
        <ul className="divide-y divide-border">
            {rows.map((row) => (
                <li
                    key={row.invoice_id}
                    className="flex items-center justify-between gap-3 py-2.5"
                >
                    <div className="min-w-0">
                        <p className="truncate text-sm font-medium">
                            {row.description}
                        </p>
                        <p className="truncate text-xs text-muted-foreground">
                            {row.student_name} · {row.unit_code} · jatuh tempo{' '}
                            <DateText value={row.due_date} />
                        </p>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        <MoneyText
                            amount={row.remaining}
                            className="text-sm font-semibold"
                        />
                        {row.whatsapp && (
                            <Button
                                asChild
                                variant="outline"
                                size="icon"
                                aria-label={`Hubungi wali ${row.student_name} lewat WhatsApp`}
                            >
                                <a
                                    href={`https://wa.me/${row.whatsapp}`}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <MessageCircle
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </a>
                            </Button>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}

function RecentCash({ rows }: { rows: YayasanDashboardData['recent_cash'] }) {
    if (rows.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Belum ada transaksi kas masuk.
            </p>
        );
    }

    return (
        <ul className="divide-y divide-border">
            {rows.map((row) => (
                <li
                    key={row.key}
                    className="flex items-center justify-between gap-3 py-2.5"
                >
                    <div className="min-w-0">
                        <p className="truncate text-sm font-medium">
                            {row.title}
                        </p>
                        <p className="truncate text-xs text-muted-foreground">
                            {row.kind} · {row.detail} ·{' '}
                            <DateText value={row.at} mode="datetime" />
                        </p>
                    </div>
                    <span className="shrink-0 text-sm font-semibold text-success tabular-nums">
                        +{formatRupiah(row.amount)}
                    </span>
                </li>
            ))}
        </ul>
    );
}
