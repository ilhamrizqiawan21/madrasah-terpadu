import { Head, router } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    ReceiptText,
    Search,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import TransactionDataController from '@/actions/App/Http/Controllers/Admin/Accounting/TransactionDataController';
import { VoucherLink } from '@/components/accounting/voucher-link';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { PeriodFilter } from '@/components/app/period-filter';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';
import type { PaginatedResource } from '@/types';

type Option = { value: string; label: string };

type Row = {
    id: number;
    unit_code: string;
    entry_date: string;
    reference_no: string;
    source_label: string;
    account: string;
    cash_box_name: string;
    direction: 'in' | 'out';
    amount: number;
    counterparty: string | null;
    description: string;
    is_reversal: boolean;
    reversed_reason: string | null;
};

type Filters = {
    period: string;
    from: string | null;
    to: string | null;
    unit: number | null;
    source: string | null;
    cash_account_id: number | null;
    cash_box_id: number | null;
    direction: 'in' | 'out' | null;
    search: string;
};

type Props = {
    rows: PaginatedResource<Row>;
    summary: { total_in: number; total_out: number; net: number };
    filters: Filters;
    periodLabel: string;
    periodOptions: Option[];
    unitScoped: boolean;
    unitOptions: Option[];
    sourceOptions: Option[];
    accountOptions: Option[];
    cashBoxOptions: Option[];
};

const ALL = 'semua';

export default function TransactionData({
    rows,
    summary,
    filters,
    periodLabel,
    periodOptions,
    unitScoped,
    unitOptions,
    sourceOptions,
    accountOptions,
    cashBoxOptions,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const query = (
        changes: Partial<
            Record<keyof Filters | 'page', string | number | null>
        >,
        q = search,
    ) =>
        Object.fromEntries(
            Object.entries({ ...filters, search: q, ...changes }).filter(
                ([, v]) => v !== null && v !== undefined && String(v) !== '',
            ),
        ) as Record<string, string>;

    const visit = (
        changes: Partial<
            Record<keyof Filters | 'page', string | number | null>
        >,
        q = search,
    ) =>
        router.get(TransactionDataController.index.url(), query(changes, q), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });

    const exportQuery = new URLSearchParams(query({ page: null })).toString();

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'date',
            label: 'Tanggal',
            className: 'whitespace-nowrap',
            render: (r) => (
                <div>
                    <DateText value={r.entry_date} />
                    {!unitScoped && (
                        <div className="text-xs text-muted-foreground">
                            {r.unit_code}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'ref',
            label: 'No. bukti',
            className: 'hidden whitespace-nowrap tabular-nums @3xl:table-cell',
            render: (r) => r.reference_no,
        },
        {
            key: 'source',
            label: 'Sumber',
            className: 'hidden whitespace-nowrap @3xl:table-cell',
            render: (r) => (
                <StatusBadge variant="muted">{r.source_label}</StatusBadge>
            ),
        },
        {
            key: 'account',
            label: 'Pos & rekening',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.account}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.cash_box_name}
                    </div>
                </div>
            ),
        },
        {
            key: 'desc',
            label: 'Keterangan',
            render: (r) => (
                <div className="max-w-80 space-y-0.5">
                    <div
                        className={cn(
                            r.reversed_reason &&
                                'text-muted-foreground line-through',
                        )}
                    >
                        {r.description}
                    </div>
                    {r.is_reversal && (
                        <StatusBadge variant="warning">Koreksi</StatusBadge>
                    )}
                    {r.reversed_reason && (
                        <StatusBadge variant="destructive">
                            Dikoreksi: {r.reversed_reason}
                        </StatusBadge>
                    )}
                </div>
            ),
        },
        {
            key: 'in',
            label: 'Masuk',
            align: 'right',
            render: (r) =>
                r.direction === 'in' ? (
                    <MoneyText amount={r.amount} className="text-success" />
                ) : (
                    ''
                ),
        },
        {
            key: 'out',
            label: 'Keluar',
            align: 'right',
            render: (r) =>
                r.direction === 'out' ? (
                    <MoneyText amount={r.amount} className="text-destructive" />
                ) : (
                    ''
                ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (r) => <VoucherLink entryId={r.id} />,
        },
    ];

    const tiles = [
        {
            label: 'Total masuk (non-SPP)',
            icon: ArrowDownLeft,
            accent: 'teal' as const,
            value: summary.total_in,
            hint: periodLabel,
        },
        {
            label: 'Total keluar',
            icon: ArrowUpRight,
            accent: 'orange' as const,
            value: summary.total_out,
            hint: periodLabel,
        },
        {
            label: 'Selisih bersih',
            icon: ArrowLeftRight,
            accent: 'blue' as const,
            value: summary.net,
            hint: 'Masuk dikurangi keluar',
            tone: summary.net < 0 ? 'text-destructive' : undefined,
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                {
                    title: 'Data Transaksi',
                    href: TransactionDataController.index.url(),
                },
            ]}
        >
            <Head title="Data Transaksi (Selain SPP)" />

            <div className="@container space-y-4">
                <PageHeader
                    icon={ReceiptText}
                    accent="blue"
                    title="Data Transaksi (Selain SPP)"
                    description="Seluruh transaksi kas masuk dan keluar di luar pembayaran SPP (uang pangkal, tagihan lain, PPDB, isi saldo, BOS, ZIS, gaji, pemasukan lain, pengeluaran, dan mutasi)."
                    actions={
                        <ExportButtons
                            pdfHref={`${TransactionDataController.exportPdf.url()}?${exportQuery}`}
                            excelHref={`${TransactionDataController.exportExcel.url()}?${exportQuery}`}
                        />
                    }
                />

                <section
                    aria-label={`Ringkasan ${periodLabel}`}
                    className="grid grid-cols-1 gap-3 @xl:grid-cols-3"
                >
                    {tiles.map((t) => (
                        <StatTile
                            key={t.label}
                            label={t.label}
                            amount={t.value}
                            hint={t.hint}
                            tone={t.tone}
                            icon={t.icon}
                            accent={t.accent}
                        />
                    ))}
                </section>

                <div className="flex flex-wrap items-center gap-2">
                    {!unitScoped && (
                        <Select
                            value={
                                filters.unit !== null
                                    ? String(filters.unit)
                                    : ALL
                            }
                            onValueChange={(v) =>
                                visit({
                                    unit: v === ALL ? null : Number(v),
                                    cash_account_id: null,
                                    cash_box_id: null,
                                    page: 1,
                                })
                            }
                        >
                            <SelectTrigger
                                className="w-full @lg:w-44"
                                aria-label="Saring unit"
                            >
                                <SelectValue placeholder="Semua unit" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Semua unit</SelectItem>
                                {unitOptions.map((u) => (
                                    <SelectItem key={u.value} value={u.value}>
                                        {u.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}

                    <PeriodFilter
                        value={{
                            period: filters.period,
                            from: filters.from,
                            to: filters.to,
                        }}
                        options={periodOptions}
                        onChange={(next) => visit({ ...next, page: 1 })}
                    />

                    <Select
                        value={filters.source ?? ALL}
                        onValueChange={(v) =>
                            visit({ source: v === ALL ? null : v, page: 1 })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-48"
                            aria-label="Saring sumber"
                        >
                            <SelectValue placeholder="Semua sumber" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua sumber</SelectItem>
                            {sourceOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={
                            filters.cash_account_id !== null
                                ? String(filters.cash_account_id)
                                : ALL
                        }
                        onValueChange={(v) =>
                            visit({
                                cash_account_id: v === ALL ? null : Number(v),
                                page: 1,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-48"
                            aria-label="Saring pos akun"
                        >
                            <SelectValue placeholder="Semua pos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua pos</SelectItem>
                            {accountOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={
                            filters.cash_box_id !== null
                                ? String(filters.cash_box_id)
                                : ALL
                        }
                        onValueChange={(v) =>
                            visit({
                                cash_box_id: v === ALL ? null : Number(v),
                                page: 1,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-48"
                            aria-label="Saring rekening"
                        >
                            <SelectValue placeholder="Semua rekening" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua rekening</SelectItem>
                            {cashBoxOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.direction ?? ALL}
                        onValueChange={(v) =>
                            visit({ direction: v === ALL ? null : v, page: 1 })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-36"
                            aria-label="Saring arah"
                        >
                            <SelectValue placeholder="Masuk & keluar" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Masuk & keluar</SelectItem>
                            <SelectItem value="in">Kas masuk</SelectItem>
                            <SelectItem value="out">Kas keluar</SelectItem>
                        </SelectContent>
                    </Select>

                    <div className="relative w-full @lg:w-60">
                        <Search
                            className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                            aria-hidden
                        />
                        <Input
                            value={search}
                            onChange={(e) => {
                                const v = e.target.value;
                                setSearch(v);
                                window.clearTimeout(timer.current);
                                timer.current = window.setTimeout(
                                    () => visit({ page: 1 }, v),
                                    300,
                                );
                            }}
                            placeholder="Cari keterangan atau no. bukti"
                            aria-label="Cari transaksi"
                            className="pl-8"
                        />
                    </div>
                </div>

                <DataTable
                    columns={columns}
                    data={rows.data}
                    rowKey={(r) => r.id}
                    loading={loading}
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
                        title: 'Belum ada transaksi non-SPP',
                        description:
                            'Transaksi selain SPP pada periode dan filter terpilih akan muncul di sini.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

TransactionData.layout = (page: ReactNode) => page;
