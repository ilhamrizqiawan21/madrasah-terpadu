import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, IdCard, Printer, Zap } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import SppCardController from '@/actions/App/Http/Controllers/Admin/SppCardController';
import { cleanQuery } from '@/components/accounting/report-filters';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ExportButtons } from '@/components/app/export-buttons';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { StudentSearch } from '@/components/app/student-search';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { PaginatedResource } from '@/types';
import { MonthInput } from '@/components/app/month-input';

type Row = {
    id: number;
    nis: string;
    name: string;
    unit: string;
    billed: number;
    paid: number;
    remaining: number;
    open_count: number;
    overdue_count: number;
};
type Option = { value: string; label: string };
type Status = 'all' | 'overdue' | 'upcoming' | 'paid';
type Filters = {
    search: string;
    unit: number | null;
    classroom: number | null;
    status: Status;
    bulk_fee: number | null;
    bulk_period: string | null;
};
type Candidate = {
    id: number;
    nis: string;
    name: string;
    invoices: number;
    amount: number;
};
type Props = {
    rows: PaginatedResource<Row>;
    counts: Record<Status, number>;
    filters: Filters;
    bulk: Candidate[];
    unitOptions: Option[];
    classroomOptions: Option[];
    feeTypeOptions: Option[];
    methodOptions: Option[];
    canPay: boolean;
};

const ALL = 'semua';
const TABS: { value: Status; label: string }[] = [
    { value: 'all', label: 'Semua' },
    { value: 'overdue', label: 'Menunggak' },
    { value: 'upcoming', label: 'Belum jatuh tempo' },
    { value: 'paid', label: 'Lunas' },
];

export default function SppCards(props: Props) {
    const {
        rows,
        counts,
        filters,
        bulk,
        unitOptions,
        classroomOptions,
        feeTypeOptions,
        methodOptions,
        canPay,
    } = props;
    const url = SppCardController.index.url();
    const [loading, setLoading] = useState(false);
    const [bulkOpen, setBulkOpen] = useState(filters.bulk_fee !== null);
    const [picked, setPicked] = useState<number[]>([]);
    const payForm = useForm({ method: 'cash', reference: '' });

    const base = {
        search: filters.search,
        unit: filters.unit,
        classroom: filters.classroom,
        status: filters.status === 'all' ? null : filters.status,
    };
    const visit = (changes: Record<string, unknown>, keepBulk = false) =>
        router.get(
            url,
            cleanQuery({
                ...base,
                ...(keepBulk
                    ? {
                          bulk_fee: filters.bulk_fee,
                          bulk_period: filters.bulk_period,
                      }
                    : {}),
                ...changes,
            }),
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    const recapQuery = new URLSearchParams(cleanQuery(base)).toString();
    const pickedTotal = bulk
        .filter((c) => picked.includes(c.id))
        .reduce((s, c) => s + c.amount, 0);

    const submitBulk = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        payForm.transform((d) => ({
            ...d,
            fee_type_id: filters.bulk_fee,
            period: filters.bulk_period,
            student_ids: picked,
        }));
        payForm.post(SppCardController.bulkPay.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setPicked([]);
                setBulkOpen(false);
                visit({});
            },
        });
    };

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
            label: 'Total beban',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => <MoneyText amount={r.billed} />,
        },
        {
            key: 'paid',
            label: 'Terbayar',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => <MoneyText amount={r.paid} />,
        },
        {
            key: 'remaining',
            label: 'Sisa piutang',
            align: 'right',
            render: (r) => (
                <MoneyText amount={r.remaining} className="font-semibold" />
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) =>
                r.overdue_count > 0 ? (
                    <StatusBadge variant="destructive">
                        Menunggak ({r.overdue_count})
                    </StatusBadge>
                ) : r.open_count > 0 ? (
                    <StatusBadge variant="warning">
                        Belum jatuh tempo
                    </StatusBadge>
                ) : r.billed > 0 ? (
                    <StatusBadge variant="success">Lunas</StatusBadge>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        Belum ada tagihan
                    </span>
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

    const select = (
        label: string,
        value: number | null,
        options: Option[],
        onChange: (v: string | null) => void,
        width: string,
    ) => (
        <Select
            value={value === null ? ALL : String(value)}
            onValueChange={(v) => onChange(v === ALL ? null : v)}
        >
            <SelectTrigger className={`w-full ${width}`} aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>Semua {label.toLowerCase()}</SelectItem>
                {options.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {o.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Keuangan Siswa', href: '#' },
                { title: 'Kartu SPP', href: url },
            ]}
        >
            <Head title="Kartu SPP" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={IdCard}
                    accent="teal"
                    title="Kartu SPP"
                    description="Rekap tagihan dan pembayaran per siswa. Buka kartu siswa untuk rincian dan kuitansi, cetak rekap, atau lunasi satu pos biaya untuk banyak siswa sekaligus."
                    actions={
                        <>
                            <ExportButtons
                                pdfHref={`${SppCardController.recapPdf.url()}?${recapQuery}`}
                            />
                            {canPay && (
                                <Button
                                    type="button"
                                    onClick={() => setBulkOpen(true)}
                                >
                                    <Zap
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Bayar cepat massal
                                </Button>
                            )}
                        </>
                    }
                />

                <div
                    role="tablist"
                    aria-label="Status pembayaran"
                    className="flex flex-wrap gap-1 rounded-lg border border-border bg-card p-1"
                >
                    {TABS.map((t) => (
                        <button
                            key={t.value}
                            type="button"
                            role="tab"
                            aria-selected={filters.status === t.value}
                            onClick={() =>
                                visit({
                                    status: t.value === 'all' ? null : t.value,
                                    page: null,
                                })
                            }
                            className={cn(
                                'rounded-md px-3 py-1.5 text-sm transition-colors',
                                filters.status === t.value
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:bg-muted',
                            )}
                        >
                            {t.label}{' '}
                            <span className="tabular-nums opacity-80">
                                ({counts[t.value]})
                            </span>
                        </button>
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <StudentSearch
                        value={filters.search}
                        className="w-full @3xl:w-72"
                    />
                    {select(
                        'Unit',
                        filters.unit,
                        unitOptions,
                        (v) => visit({ unit: v, classroom: null, page: null }),
                        '@lg:w-48',
                    )}
                    {select(
                        'Rombel',
                        filters.classroom,
                        classroomOptions,
                        (v) => visit({ classroom: v, page: null }),
                        '@lg:w-40',
                    )}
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
                            'Ubah kata kunci, tab, atau saringan untuk menemukan siswa.',
                    }}
                />
            </div>

            <FormDialog
                open={bulkOpen}
                onOpenChange={setBulkOpen}
                title="Bayar cepat massal"
                description="Lunasi sisa tagihan satu pos biaya untuk banyak siswa sekaligus. Siswa diambil dari saringan unit, rombel, dan pencarian di halaman ini. Setiap siswa mendapat kuitansi sendiri."
                onSubmit={submitBulk}
                processing={payForm.processing}
                submitLabel={
                    picked.length > 0
                        ? `Lunasi ${picked.length} siswa · ${formatRupiah(pickedTotal)}`
                        : 'Lunasi'
                }
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="bulk-fee">Pos biaya</Label>
                        <Select
                            value={
                                filters.bulk_fee === null
                                    ? undefined
                                    : String(filters.bulk_fee)
                            }
                            onValueChange={(v) => {
                                setPicked([]);
                                visit(
                                    {
                                        bulk_fee: v,
                                        bulk_period: filters.bulk_period,
                                    },
                                    false,
                                );
                            }}
                        >
                            <SelectTrigger id="bulk-fee">
                                <SelectValue placeholder="Pilih pos biaya" />
                            </SelectTrigger>
                            <SelectContent>
                                {feeTypeOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bulk-period">
                            Periode (kosong = semua bulan)
                        </Label>
                        <MonthInput
                            id="bulk-period"
                            value={filters.bulk_period ?? ''}
                            onChange={(e) => {
                                setPicked([]);
                                visit(
                                    {
                                        bulk_fee: filters.bulk_fee,
                                        bulk_period: e.target.value || null,
                                    },
                                    false,
                                );
                            }}
                        />
                    </div>

                    <div className="sm:col-span-2">
                        {filters.bulk_fee === null ? (
                            <p className="text-sm text-muted-foreground">
                                Pilih pos biaya untuk menampilkan siswa yang
                                punya tagihan terbuka.
                            </p>
                        ) : bulk.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Tidak ada siswa dengan tagihan terbuka untuk pos
                                dan periode ini.
                            </p>
                        ) : (
                            <div className="space-y-2">
                                <label className="flex items-center gap-2 text-sm font-medium">
                                    <Checkbox
                                        checked={picked.length === bulk.length}
                                        onCheckedChange={(v) =>
                                            setPicked(
                                                v === true
                                                    ? bulk.map((c) => c.id)
                                                    : [],
                                            )
                                        }
                                    />
                                    Centang semua ({bulk.length} siswa)
                                </label>
                                <ul className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border">
                                    {bulk.map((c) => (
                                        <li key={c.id}>
                                            <label className="flex items-center gap-3 px-3 py-2 text-sm">
                                                <Checkbox
                                                    checked={picked.includes(
                                                        c.id,
                                                    )}
                                                    onCheckedChange={(v) =>
                                                        setPicked((p) =>
                                                            v === true
                                                                ? [...p, c.id]
                                                                : p.filter(
                                                                      (x) =>
                                                                          x !==
                                                                          c.id,
                                                                  ),
                                                        )
                                                    }
                                                />
                                                <span className="flex-1">
                                                    {c.name}
                                                    <span className="block text-xs text-muted-foreground">
                                                        NIS {c.nis} ·{' '}
                                                        {c.invoices} tagihan
                                                    </span>
                                                </span>
                                                <MoneyText
                                                    amount={c.amount}
                                                    className="font-medium"
                                                />
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                                <InputError
                                    message={
                                        (
                                            payForm.errors as Record<
                                                string,
                                                string
                                            >
                                        ).student_ids
                                    }
                                />
                            </div>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="bulk-method">Metode pembayaran</Label>
                        <Select
                            value={payForm.data.method}
                            onValueChange={(v) => payForm.setData('method', v)}
                        >
                            <SelectTrigger id="bulk-method">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {methodOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bulk-ref">
                            Referensi / bank pengirim (opsional)
                        </Label>
                        <Input
                            id="bulk-ref"
                            value={payForm.data.reference}
                            onChange={(e) =>
                                payForm.setData('reference', e.target.value)
                            }
                            maxLength={120}
                        />
                    </div>
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

SppCards.layout = (page: ReactNode) => page;
