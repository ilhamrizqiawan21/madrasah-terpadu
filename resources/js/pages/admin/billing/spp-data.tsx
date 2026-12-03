import { Head, Link, router } from '@inertiajs/react';
import { BadgeCheck, Hourglass, ReceiptText } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import SppDataController from '@/actions/App/Http/Controllers/Admin/SppDataController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { ErrorState } from '@/components/app/error-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';
import type { PaginatedResource } from '@/types';

type Tab = 'payments' | 'recap';

type PaymentRow = {
    id: number;
    payment_id: number;
    student_id: number;
    student_name: string;
    student_nis: string;
    classroom_name: string;
    receipt_number: string;
    paid_at: string;
    period: string | null;
    period_label: string;
    amount: number;
    method_label: string;
    receiver_name: string;
    is_reversed: boolean;
    reversed_at: string | null;
    reversal_reason: string | null;
};

type MonthCell = {
    status: 'paid' | 'partial' | 'unpaid' | 'none';
    billed: number;
    paid: number;
    remaining: number;
};

type RecapRow = {
    student_id: number;
    student_nis: string;
    student_name: string;
    classroom_name: string;
    months: Record<string, MonthCell>;
    total_billed: number;
    total_paid: number;
    total_remaining: number;
};

type MonthOption = {
    value: string;
    label: string;
    short: string;
};

type Filters = {
    tab: Tab;
    unit_id: string;
    academic_year: string;
    classroom_id: string;
    month: string;
    status: string;
    search: string;
};

type Props = {
    tab: Tab;
    payments: PaginatedResource<PaymentRow> | null;
    recap: PaginatedResource<RecapRow> | null;
    summary: {
        total_billed: number;
        total_paid: number;
        total_remaining: number;
    };
    months: MonthOption[];
    units: { id: number; code: string; name: string }[];
    academicYears: { value: string; label: string }[];
    classrooms: { id: number; name: string }[];
    unitLocked: boolean;
    filters: Filters;
};

const ALL_VALUE = 'semua';

const TABS: { value: Tab; label: string }[] = [
    { value: 'payments', label: 'Pembayaran' },
    { value: 'recap', label: 'Rekap per siswa' },
];

function recapBadgeVariant(status: MonthCell['status']): StatusBadgeVariant {
    switch (status) {
        case 'paid':
            return 'success';
        case 'partial':
            return 'warning';
        case 'unpaid':
            return 'destructive';
        default:
            return 'muted';
    }
}

function recapBadgeLabel(status: MonthCell['status']): string {
    switch (status) {
        case 'paid':
            return 'Lunas';
        case 'partial':
            return 'Sebagian';
        case 'unpaid':
            return 'Belum';
        default:
            return '-';
    }
}

export default function SppDataIndex({
    tab,
    payments,
    recap,
    summary,
    months,
    units,
    academicYears,
    classrooms,
    unitLocked,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);

    function visitFilters(next: Partial<Filters>, page?: number) {
        const merged: Filters = {
            tab: filters.tab,
            unit_id: filters.unit_id,
            academic_year: filters.academic_year,
            classroom_id: filters.classroom_id,
            month: filters.month,
            status: filters.status,
            search,
            ...next,
        };

        router.get(
            SppDataController.index.url({
                query: {
                    tab: merged.tab === 'recap' ? 'recap' : undefined,
                    unit_id: merged.unit_id || undefined,
                    academic_year: merged.academic_year || undefined,
                    classroom_id: merged.classroom_id || undefined,
                    month: merged.month || undefined,
                    status: merged.status || undefined,
                    search: merged.search || undefined,
                    page: page && page > 1 ? page : undefined,
                },
            }),
            {},
            {
                preserveState: true,
                replace: true,
                onStart: () => {
                    setLoading(true);
                    setLoadFailed(false);
                },
                onFinish: () => setLoading(false),
                onError: () => setLoadFailed(true),
            },
        );
    }

    const hasOptionalFilters =
        filters.classroom_id !== '' ||
        filters.month !== '' ||
        filters.status !== '' ||
        filters.search !== '';

    const paymentColumns: DataTableColumn<PaymentRow>[] = [
        {
            key: 'paid_at',
            label: 'Tanggal',
            render: (row) => (
                <DateText
                    value={row.paid_at}
                    mode="datetime"
                    className="whitespace-nowrap text-xs"
                />
            ),
        },
        {
            key: 'receipt_number',
            label: 'No. Kuitansi',
            render: (row) => (
                <span className="font-mono text-xs tabular-nums">
                    {row.receipt_number}
                </span>
            ),
        },
        {
            key: 'student_name',
            label: 'Siswa',
            render: (row) => (
                <Link
                    href={InvoiceController.studentCard.url(row.student_id)}
                    className="font-medium text-foreground hover:text-primary hover:underline"
                >
                    {row.student_name}
                </Link>
            ),
        },
        {
            key: 'student_nis',
            label: 'NIS',
            render: (row) => (
                <span className="text-xs tabular-nums text-muted-foreground">
                    {row.student_nis}
                </span>
            ),
        },
        {
            key: 'classroom_name',
            label: 'Rombel',
            render: (row) => <span className="text-xs">{row.classroom_name}</span>,
        },
        {
            key: 'period_label',
            label: 'Bulan tagihan',
            render: (row) => (
                <span className="whitespace-nowrap text-xs">
                    {row.period_label}
                </span>
            ),
        },
        {
            key: 'amount',
            label: 'Nominal',
            align: 'right',
            render: (row) => (
                <MoneyText
                    amount={row.amount}
                    className={cn(
                        'font-medium',
                        row.is_reversed && 'text-muted-foreground line-through',
                    )}
                />
            ),
        },
        {
            key: 'method_label',
            label: 'Metode/kanal',
            render: (row) => <span className="text-xs">{row.method_label}</span>,
        },
        {
            key: 'receiver_name',
            label: 'Penerima',
            render: (row) => <span className="text-xs">{row.receiver_name}</span>,
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) =>
                row.is_reversed ? (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <span>
                                <StatusBadge variant="destructive">
                                    Dibatalkan
                                </StatusBadge>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent>
                            {row.reversal_reason
                                ? `Alasan: ${row.reversal_reason}`
                                : 'Pembayaran dibatalkan'}
                        </TooltipContent>
                    </Tooltip>
                ) : (
                    <StatusBadge variant="success">Sah</StatusBadge>
                ),
        },
    ];

    const visibleMonths =
        filters.month !== ''
            ? months.filter((m) => m.value === filters.month)
            : months;

    const recapColumns: DataTableColumn<RecapRow>[] = [
        {
            key: 'student_nis',
            label: 'NIS',
            render: (row) => (
                <span className="text-xs tabular-nums text-muted-foreground">
                    {row.student_nis}
                </span>
            ),
        },
        {
            key: 'student_name',
            label: 'Siswa',
            render: (row) => (
                <Link
                    href={InvoiceController.studentCard.url(row.student_id)}
                    className="whitespace-nowrap font-medium text-foreground hover:text-primary hover:underline"
                >
                    {row.student_name}
                </Link>
            ),
        },
        {
            key: 'classroom_name',
            label: 'Rombel',
            render: (row) => (
                <span className="whitespace-nowrap text-xs">
                    {row.classroom_name}
                </span>
            ),
        },
        ...visibleMonths.map(
            (m): DataTableColumn<RecapRow> => ({
                key: `m_${m.value}`,
                label: m.short,
                align: 'center',
                render: (row) => {
                    const cell = row.months[m.value];
                    if (!cell || cell.status === 'none') {
                        return (
                            <span className="text-xs text-muted-foreground">
                                -
                            </span>
                        );
                    }

                    return (
                        <StatusBadge variant={recapBadgeVariant(cell.status)}>
                            {recapBadgeLabel(cell.status)}
                        </StatusBadge>
                    );
                },
            }),
        ),
        {
            key: 'total_billed',
            label: 'Tertagih',
            align: 'right',
            render: (row) => <MoneyText amount={row.total_billed} />,
        },
        {
            key: 'total_paid',
            label: 'Terbayar',
            align: 'right',
            render: (row) => <MoneyText amount={row.total_paid} />,
        },
        {
            key: 'total_remaining',
            label: 'Sisa',
            align: 'right',
            render: (row) => (
                <MoneyText
                    amount={row.total_remaining}
                    className={cn(
                        'font-medium',
                        row.total_remaining > 0 && 'text-destructive',
                    )}
                />
            ),
        },
    ];

    const statusOptions =
        tab === 'payments'
            ? [
                  { value: 'active', label: 'Sah' },
                  { value: 'reversed', label: 'Dibatalkan' },
              ]
            : [
                  { value: 'paid', label: 'Lunas' },
                  { value: 'partial', label: 'Sebagian' },
                  { value: 'unpaid', label: 'Belum bayar' },
              ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Keuangan Siswa', href: '#' },
                { title: 'Data SPP', href: SppDataController.index.url() },
            ]}
        >
            <Head title="Data SPP" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={ReceiptText}
                    accent="teal"
                    title="Data SPP"
                    description="Daftar pembayaran dan rekap status SPP per siswa dalam satu unit dan tahun ajaran."
                    actions={<ExportButtons current />}
                />

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <StatTile
                        label="Tertagih"
                        amount={summary.total_billed}
                        accent="teal"
                        icon={ReceiptText}
                    />
                    <StatTile
                        label="Terbayar"
                        amount={summary.total_paid}
                        accent="blue"
                        icon={BadgeCheck}
                    />
                    <StatTile
                        label="Sisa"
                        amount={summary.total_remaining}
                        accent="amber"
                        icon={Hourglass}
                        tone={
                            summary.total_remaining > 0
                                ? 'text-destructive'
                                : undefined
                        }
                    />
                </div>

                <div
                    role="tablist"
                    aria-label="Tampilan data SPP"
                    className="flex flex-wrap gap-1 rounded-lg border border-border bg-card p-1"
                >
                    {TABS.map((t) => {
                        const active = tab === t.value;

                        return (
                            <button
                                key={t.value}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() =>
                                    visitFilters(
                                        { tab: t.value, status: '' },
                                        1,
                                    )
                                }
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    active
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                {t.label}
                            </button>
                        );
                    })}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={filters.unit_id}
                        disabled={unitLocked && units.length <= 1}
                        onValueChange={(value) =>
                            visitFilters(
                                { unit_id: value, classroom_id: '' },
                                1,
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-40"
                            aria-label="Filter unit"
                        >
                            <SelectValue placeholder="Pilih unit" />
                        </SelectTrigger>
                        <SelectContent>
                            {units.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.academic_year}
                        onValueChange={(value) =>
                            visitFilters(
                                {
                                    academic_year: value,
                                    classroom_id: '',
                                    month: '',
                                },
                                1,
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-36"
                            aria-label="Filter tahun ajaran"
                        >
                            <SelectValue placeholder="Tahun ajaran" />
                        </SelectTrigger>
                        <SelectContent>
                            {academicYears.map((y) => (
                                <SelectItem key={y.value} value={y.value}>
                                    {y.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.classroom_id || ALL_VALUE}
                        onValueChange={(value) =>
                            visitFilters(
                                {
                                    classroom_id:
                                        value === ALL_VALUE ? '' : value,
                                },
                                1,
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-40"
                            aria-label="Filter rombel"
                        >
                            <SelectValue placeholder="Semua rombel" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua rombel
                            </SelectItem>
                            {classrooms.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.month || ALL_VALUE}
                        onValueChange={(value) =>
                            visitFilters(
                                {
                                    month: value === ALL_VALUE ? '' : value,
                                },
                                1,
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-36"
                            aria-label="Filter bulan"
                        >
                            <SelectValue placeholder="Semua bulan" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua bulan
                            </SelectItem>
                            {months.map((m) => (
                                <SelectItem key={m.value} value={m.value}>
                                    {m.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status || ALL_VALUE}
                        onValueChange={(value) =>
                            visitFilters(
                                {
                                    status: value === ALL_VALUE ? '' : value,
                                },
                                1,
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-36"
                            aria-label="Filter status"
                        >
                            <SelectValue placeholder="Semua status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            {statusOptions.map((opt) => (
                                <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <form
                        className="flex w-full items-center gap-2 sm:w-auto"
                        onSubmit={(e) => {
                            e.preventDefault();
                            visitFilters({ search }, 1);
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama, NIS, kuitansi..."
                            aria-label="Cari siswa atau kuitansi"
                            className="w-full sm:w-52"
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>

                    {hasOptionalFilters && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                visitFilters(
                                    {
                                        classroom_id: '',
                                        month: '',
                                        status: '',
                                        search: '',
                                    },
                                    1,
                                );
                            }}
                        >
                            Atur ulang
                        </Button>
                    )}
                </div>

                {loadFailed ? (
                    <ErrorState
                        title="Gagal memuat data SPP"
                        description="Periksa koneksi Anda lalu coba muat ulang."
                        onRetry={() => visitFilters({})}
                    />
                ) : tab === 'recap' && recap !== null ? (
                    <DataTable
                        columns={recapColumns}
                        data={recap.data}
                        rowKey={(row) => row.student_id}
                        loading={loading}
                        pagination={{
                            currentPage: recap.meta.current_page,
                            lastPage: recap.meta.last_page,
                            perPage: recap.meta.per_page,
                            total: recap.meta.total,
                            from: recap.meta.from,
                            to: recap.meta.to,
                        }}
                        onPageChange={(page) => visitFilters({}, page)}
                        empty={{
                            title: hasOptionalFilters
                                ? 'Tidak ada siswa yang cocok'
                                : 'Belum ada data siswa SPP',
                            description: hasOptionalFilters
                                ? 'Ubah filter atau kata kunci pencarian untuk melihat data lainnya.'
                                : 'Belum ada tagihan atau rombel SPP pada unit dan tahun ajaran ini.',
                        }}
                    />
                ) : (
                    <DataTable
                        columns={paymentColumns}
                        data={payments?.data ?? []}
                        rowKey={(row) => row.id}
                        loading={loading}
                        pagination={
                            payments
                                ? {
                                      currentPage: payments.meta.current_page,
                                      lastPage: payments.meta.last_page,
                                      perPage: payments.meta.per_page,
                                      total: payments.meta.total,
                                      from: payments.meta.from,
                                      to: payments.meta.to,
                                  }
                                : undefined
                        }
                        onPageChange={(page) => visitFilters({}, page)}
                        empty={{
                            title: hasOptionalFilters
                                ? 'Tidak ada pembayaran SPP yang cocok'
                                : 'Belum ada pembayaran SPP',
                            description: hasOptionalFilters
                                ? 'Ubah filter atau kata kunci pencarian untuk melihat pembayaran lainnya.'
                                : 'Belum ada pembayaran tagihan kategori SPP pada unit dan tahun ajaran ini.',
                        }}
                    />
                )}
            </div>
        </StaffLayout>
    );
}

SppDataIndex.layout = (page: ReactNode) => page;
