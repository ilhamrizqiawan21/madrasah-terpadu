import { Head, router } from '@inertiajs/react';
import { BookCheck, BookOpen, Coins, Library } from 'lucide-react';
import type { ReactNode } from 'react';
import OperationalReportController from '@/actions/App/Http/Controllers/Admin/OperationalReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type LoanRow = {
    id: number;
    unit: string;
    book_title: string;
    book_code: string;
    student_name: string;
    student_nis: string;
    borrowed_on: string;
    due_on: string;
    returned_on: string | null;
    status: string;
    fine_amount: number;
};

type Props = {
    loans: PaginatedResource<LoanRow>;
    summary: {
        total_stock: number;
        total_available: number;
        active_loans: number;
        total_fines: number;
    };
    units: { id: number; code: string; name: string }[];
    filters: { unit_id: number | null; status: string };
};

const ALL_VALUE = 'semua';

export default function LibraryReport({
    loans,
    summary,
    units,
    filters,
}: Props) {
    const applyFilters = (next: {
        unit_id?: number | null;
        status?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextStatus =
            next.status !== undefined ? next.status : filters.status;

        router.get(
            OperationalReportController.library.url(),
            {
                unit_id: nextUnit ?? undefined,
                status: nextStatus || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<LoanRow>[] = [
        {
            key: 'book',
            label: 'Buku & Peminjam',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.book_title}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {row.book_code} · {row.unit} · {row.student_name} (
                        {row.student_nis})
                    </div>
                </div>
            ),
        },
        {
            key: 'dates',
            label: 'Pinjam / Tempo',
            render: (row) => (
                <div className="text-sm tabular-nums">
                    <DateText value={row.borrowed_on} /> –{' '}
                    <DateText value={row.due_on} />
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) =>
                row.status === 'returned' ? (
                    <StatusBadge variant="success">Dikembalikan</StatusBadge>
                ) : (
                    <StatusBadge variant="warning">Dipinjam</StatusBadge>
                ),
        },
        {
            key: 'fine',
            label: 'Denda',
            align: 'right',
            render: (row) =>
                row.fine_amount > 0 ? (
                    <MoneyText amount={row.fine_amount} />
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Laporan Perpustakaan',
                    href: OperationalReportController.library.url(),
                },
            ]}
        >
            <Head title="Laporan Perpustakaan" />

            <div className="space-y-6">
                <PageHeader
                    title="Laporan Perpustakaan"
                    description="Ringkasan stok koleksi buku, sirkulasi peminjaman, dan total denda perpustakaan."
                    actions={<ExportButtons current />}
                />

                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <StatTile
                        label="Total Eksemplar"
                        value={summary.total_stock}
                        icon={Library}
                        accent="blue"
                    />
                    <StatTile
                        label="Tersedia di Rak"
                        value={summary.total_available}
                        icon={BookCheck}
                        accent="teal"
                    />
                    <StatTile
                        label="Sedang Dipinjam"
                        value={summary.active_loans}
                        icon={BookOpen}
                        accent="amber"
                    />
                    <StatTile
                        label="Total Denda"
                        amount={summary.total_fines}
                        icon={Coins}
                        accent="orange"
                    />
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <Select
                        value={
                            filters.unit_id
                                ? String(filters.unit_id)
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                unit_id:
                                    value === ALL_VALUE ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua unit" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua unit
                            </SelectItem>
                            {units.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.code} — {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                status: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            <SelectItem value="borrowed">Dipinjam</SelectItem>
                            <SelectItem value="returned">
                                Dikembalikan
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={loans.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: loans.meta.current_page,
                        lastPage: loans.meta.last_page,
                        perPage: loans.meta.per_page,
                        total: loans.meta.total,
                        from: loans.meta.from,
                        to: loans.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada riwayat peminjaman',
                        description:
                            'Sirkulasi peminjaman buku akan tampil di sini.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

LibraryReport.layout = (page: ReactNode) => page;
