import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import SppCardController from '@/actions/App/Http/Controllers/Admin/SppCardController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { StudentSearch } from '@/components/app/student-search';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import type { PaginatedResource } from '@/types';

type Row = {
    id: number;
    nis: string;
    name: string;
    unit: string;
    billed: number;
    paid: number;
    remaining: number;
    open_count: number;
};
type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string; unit: number | null; arrears: boolean };
    unitOptions: { value: string; label: string }[];
};

const ALL = 'semua';

export default function SppCards({ rows, filters, unitOptions }: Props) {
    const [loading, setLoading] = useState(false);
    const visit = (changes: Record<string, string | number | null>) =>
        router.get(
            SppCardController.index.url(),
            Object.fromEntries(
                Object.entries({
                    search: filters.search,
                    unit: filters.unit,
                    arrears: filters.arrears ? 1 : null,
                    ...changes,
                }).filter(([, v]) => v !== null && String(v) !== ''),
            ) as Record<string, string>,
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'name',
            label: 'Siswa',
            render: (r) => (
                <Link
                    href={InvoiceController.studentCard.url(r.id)}
                    className="font-medium hover:underline"
                >
                    {r.name}
                    <div className="text-xs font-normal text-muted-foreground">
                        NIS {r.nis} · {r.unit}
                    </div>
                </Link>
            ),
        },
        {
            key: 'billed',
            label: 'Total tagihan',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => <MoneyText amount={r.billed} />,
        },
        {
            key: 'paid',
            label: 'Dibayar',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => <MoneyText amount={r.paid} />,
        },
        {
            key: 'remaining',
            label: 'Sisa',
            align: 'right',
            render: (r) => (
                <div className="space-y-0.5">
                    <MoneyText amount={r.remaining} className="font-semibold" />
                    {r.open_count > 0 ? (
                        <div>
                            <StatusBadge variant="warning">
                                {r.open_count} belum lunas
                            </StatusBadge>
                        </div>
                    ) : (
                        r.billed > 0 && (
                            <div>
                                <StatusBadge variant="success">
                                    Lunas
                                </StatusBadge>
                            </div>
                        )
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-1">
                    <Button
                        size="icon"
                        variant="ghost"
                        asChild
                        aria-label={`Cetak kartu ${r.name}`}
                    >
                        <a
                            href={SppCardController.pdf.url(r.id)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Printer className="size-4" />
                        </a>
                    </Button>
                    <Button
                        size="icon"
                        variant="ghost"
                        asChild
                        aria-label={`Buka kartu ${r.name}`}
                    >
                        <Link href={InvoiceController.studentCard.url(r.id)}>
                            <ChevronRight className="size-4" />
                        </Link>
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Keuangan Siswa', href: '#' },
                { title: 'Kartu SPP', href: SppCardController.index.url() },
            ]}
        >
            <Head title="Kartu SPP" />
            <div className="@container space-y-4">
                <PageHeader
                    title="Kartu SPP"
                    description="Cari siswa untuk melihat semua tagihan, sisa tunggakan, dan riwayat pembayarannya, lalu cetak kartunya."
                />

                <div className="flex flex-wrap items-center gap-3">
                    <StudentSearch
                        value={filters.search}
                        className="w-full @3xl:w-72"
                    />
                    <Select
                        value={
                            filters.unit === null ? ALL : String(filters.unit)
                        }
                        onValueChange={(v) =>
                            visit({ unit: v === ALL ? null : v, page: null })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-52"
                            aria-label="Saring unit"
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
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={filters.arrears}
                            onCheckedChange={(v) =>
                                visit({
                                    arrears: v === true ? 1 : null,
                                    page: null,
                                })
                            }
                        />
                        Hanya yang belum lunas
                    </label>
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
                        title: 'Siswa tidak ditemukan',
                        description:
                            'Ubah kata kunci atau saringan untuk menemukan siswa.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

SppCards.layout = (page: ReactNode) => page;
