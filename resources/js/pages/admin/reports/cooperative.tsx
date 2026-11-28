import { Head, router } from '@inertiajs/react';
import {
    Boxes,
    Coins,
    Receipt,
    Search,
    ShoppingBag,
    Wallet,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useRef, useState } from 'react';
import CooperativeReportController from '@/actions/App/Http/Controllers/Admin/CooperativeReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import type { PeriodValue } from '@/components/app/period-filter';
import { PeriodFilter } from '@/components/app/period-filter';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import { ChartCard } from '@/components/charts/chart-card';
import { ProgressBars } from '@/components/charts/progress-bars';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type Option = { value: string; label: string };

type Row = {
    id: number;
    sold_at: string;
    nis: string;
    student_name: string;
    classroom: string;
    unit_code: string;
    item: string;
    qty: number;
    unit_price: number;
    total: number;
    payment_method: 'wallet' | 'invoice';
    payment_label: string;
};

type Filters = PeriodValue & {
    unit: number | null;
    classroom: number | null;
    method: string | null;
    search: string;
};

type Props = {
    rows: PaginatedResource<Row>;
    summary: {
        revenue: number;
        qty: number;
        count: number;
        wallet: number;
        invoice: number;
    };
    topItems: { label: string; qty: number; revenue: number }[];
    filters: Filters;
    periodLabel: string;
    periodOptions: Option[];
    unitOptions: Option[];
    classroomOptions: Option[];
    methodOptions: Option[];
};

const ALL = 'all';

export default function CooperativeReport({
    rows,
    summary,
    topItems,
    filters,
    periodLabel,
    periodOptions,
    unitOptions,
    classroomOptions,
    methodOptions,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const timer = useRef<number | undefined>(undefined);

    const query = (next: Partial<Filters> & { page?: number }) => {
        const merged = { ...filters, search, ...next };

        return {
            period: merged.period,
            from:
                merged.period === 'range'
                    ? (merged.from ?? undefined)
                    : undefined,
            to:
                merged.period === 'range'
                    ? (merged.to ?? undefined)
                    : undefined,
            unit: merged.unit ?? undefined,
            classroom: merged.classroom ?? undefined,
            method: merged.method ?? undefined,
            search: merged.search.trim() || undefined,
            page: next.page && next.page > 1 ? next.page : undefined,
        };
    };
    const visit = (next: Partial<Filters> & { page?: number }) =>
        router.get(
            CooperativeReportController.index.url({ query: query(next) }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const exportUrl = (format: 'pdf' | 'excel') =>
        CooperativeReportController.index.url({
            query: { ...query({ page: 1 }), export: format },
        });

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'sold_at',
            label: 'Tanggal',
            render: (r) => (
                <span className="text-xs whitespace-nowrap tabular-nums">
                    {formatDateTime(r.sold_at)}
                </span>
            ),
        },
        {
            key: 'student',
            label: 'Siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.student_name}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.nis} · {r.classroom}
                    </div>
                </div>
            ),
        },
        { key: 'item', label: 'Barang & ukuran', render: (r) => r.item },
        { key: 'qty', label: 'Qty', align: 'center', render: (r) => r.qty },
        {
            key: 'unit_price',
            label: 'Harga satuan',
            align: 'right',
            className: 'hidden @3xl:table-cell',
            render: (r) => <MoneyText amount={r.unit_price} />,
        },
        {
            key: 'total',
            label: 'Total',
            align: 'right',
            render: (r) => <MoneyText amount={r.total} />,
        },
        {
            key: 'method',
            label: 'Metode bayar',
            render: (r) => (
                <StatusBadge
                    variant={
                        r.payment_method === 'wallet' ? 'success' : 'attention'
                    }
                >
                    {r.payment_label}
                </StatusBadge>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                {
                    title: 'Penjualan Koperasi & Seragam',
                    href: CooperativeReportController.index.url(),
                },
            ]}
        >
            <Head title="Penjualan Koperasi & Seragam" />

            <div className="@container space-y-4">
                <PageHeader
                    icon={ShoppingBag}
                    accent="violet"
                    title="Penjualan Koperasi & Seragam"
                    description="Realisasi penjualan seragam, buku, dan atribut ke siswa. Penjualan yang dibatalkan tidak dihitung."
                    actions={
                        <ExportButtons
                            pdfHref={exportUrl('pdf')}
                            excelHref={exportUrl('excel')}
                        />
                    }
                />

                <div className="flex flex-wrap gap-2">
                    <div className="relative w-full @3xl:w-60">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            strokeWidth={1.75}
                        />
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => {
                                const v = e.target.value;
                                setSearch(v);
                                window.clearTimeout(timer.current);
                                timer.current = window.setTimeout(
                                    () => visit({ search: v, page: 1 }),
                                    300,
                                );
                            }}
                            placeholder="Cari barang atau siswa"
                            aria-label="Cari barang atau siswa"
                            className="pl-9"
                        />
                    </div>
                    <PeriodFilter
                        value={filters}
                        options={periodOptions}
                        onChange={(c) => visit({ ...c, page: 1 })}
                    />
                    {(
                        [
                            ['unit', 'Semua unit', unitOptions],
                            ['classroom', 'Semua rombel', classroomOptions],
                            ['method', 'Semua jalur bayar', methodOptions],
                        ] as const
                    ).map(([key, allLabel, options]) => (
                        <Select
                            key={key}
                            value={
                                filters[key] === null
                                    ? ALL
                                    : String(filters[key])
                            }
                            onValueChange={(v) =>
                                visit({
                                    [key]:
                                        v === ALL
                                            ? null
                                            : key === 'method'
                                              ? v
                                              : Number(v),
                                    ...(key === 'unit'
                                        ? { classroom: null }
                                        : {}),
                                    page: 1,
                                })
                            }
                        >
                            <SelectTrigger
                                className="w-full @lg:w-44"
                                aria-label={allLabel}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>{allLabel}</SelectItem>
                                {options.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    ))}
                </div>

                <section
                    aria-label={`Ringkasan ${periodLabel}`}
                    className="grid grid-cols-2 gap-3 @3xl:grid-cols-4"
                >
                    <StatTile
                        label="Total omzet"
                        amount={summary.revenue}
                        hint={periodLabel}
                        icon={Coins}
                        accent="teal"
                    />
                    <StatTile
                        label="Barang terjual"
                        value={`${summary.qty.toLocaleString('id-ID')} pcs`}
                        hint={`${summary.count.toLocaleString('id-ID')} transaksi`}
                        icon={Boxes}
                        accent="amber"
                    />
                    <StatTile
                        label="Potong saldo"
                        amount={summary.wallet}
                        hint="Langsung lunas"
                        icon={Wallet}
                        accent="blue"
                    />
                    <StatTile
                        label="Jadi tagihan"
                        amount={summary.invoice}
                        hint="Dibayar di Kasir Sekolah"
                        icon={Receipt}
                        accent="magenta"
                    />
                </section>

                {topItems.length > 0 && (
                    <ChartCard
                        title="Barang terlaris"
                        description="Omzet per barang dan ukuran pada periode ini."
                    >
                        <ProgressBars
                            items={topItems.map((t) => ({
                                label: t.label,
                                sublabel: `${t.qty} pcs`,
                                value: t.revenue,
                            }))}
                            accent="teal"
                        />
                    </ChartCard>
                )}

                <DataTable
                    columns={columns}
                    data={rows.data}
                    rowKey={(r) => r.id}
                    pagination={{
                        currentPage: rows.meta.current_page,
                        lastPage: rows.meta.last_page,
                        perPage: rows.meta.per_page,
                        total: rows.meta.total,
                        from: rows.meta.from,
                        to: rows.meta.to,
                    }}
                    onPageChange={(page) => visit({ page })}
                    empty={{
                        title: 'Tidak ada penjualan pada periode ini',
                        description:
                            'Ubah periode atau saringan, atau catat penjualan di Fasilitas › Penjualan Koperasi.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

CooperativeReport.layout = (page: ReactNode) => page;
