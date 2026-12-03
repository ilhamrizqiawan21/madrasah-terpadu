import { Head, router, useForm } from '@inertiajs/react';
import {
    ArrowDownCircle,
    ArrowUpCircle,
    Ban,
    HandHeart,
    Search,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import ZisController from '@/actions/App/Http/Controllers/Admin/Accounting/ZisController';
import { digits } from '@/components/accounting/bos-scope';
import { VoucherLink } from '@/components/accounting/voucher-link';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { ExportButtons } from '@/components/app/export-buttons';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { PeriodFilter } from '@/components/app/period-filter';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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

type Option = { value: string; label: string };
type Kind = 'receipt' | 'distribution';
type Row = {
    id: number;
    kind: Kind;
    category: string;
    transaction_date: string;
    amount: number;
    cash_box: 'cash' | 'bank';
    party_type: string;
    party_name: string;
    reference_no: string | null;
    notes: string | null;
    cancelled: boolean;
    cancel_reason: string | null;
    recorder: string;
    cash_entry_id: number;
};
type Filters = {
    period: string;
    from: string | null;
    to: string | null;
    unit: number;
    kind: Kind | null;
    category: string | null;
    search: string;
};

type Props = {
    rows: PaginatedResource<Row>;
    balances: Record<string, number>;
    summary: { in: number; out: number };
    filters: Filters;
    periodLabel: string;
    periodOptions: Option[];
    unitOptions: Option[];
    categoryOptions: Option[];
    donorOptions: Option[];
    recipientOptions: Option[];
    cashBoxesByUnit: Record<
        number,
        {
            id: number;
            unit_id: number;
            kind: string;
            name: string;
            is_default: boolean;
        }[]
    >;
    today: string;
};

const ALL = 'semua';

export default function Zis(props: Props) {
    const {
        rows,
        balances,
        summary,
        filters,
        periodLabel,
        periodOptions,
        unitOptions,
        categoryOptions,
        donorOptions,
        recipientOptions,
        cashBoxesByUnit,
        today,
    } = props;
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const timer = useRef<number | undefined>(undefined);
    const [open, setOpen] = useState<Kind | null>(null);
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const availableBoxes = cashBoxesByUnit[filters.unit] ?? [];
    const defaultCashBoxId = String(
        (
            availableBoxes.find((b) => b.is_default && b.kind === 'cash') ??
            availableBoxes[0]
        )?.id ?? '',
    );
    const form = useForm({
        unit_id: String(filters.unit),
        kind: 'receipt' as Kind,
        category: 'infaq',
        transaction_date: today,
        amount: '',
        cash_box_id: defaultCashBoxId,
        party_type: '',
        party_name: '',
        reference_no: '',
        notes: '',
    });
    const cancelForm = useForm({ reason: '' });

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
        router.get(ZisController.index.url(), query(changes, q), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    const exportQuery = new URLSearchParams(query({ page: null })).toString();

    const openForm = (kind: Kind) => {
        form.clearErrors();
        form.setData({
            unit_id: String(filters.unit),
            kind,
            category: filters.category ?? 'infaq',
            transaction_date: today,
            amount: '',
            cash_box_id: defaultCashBoxId,
            party_type: kind === 'receipt' ? 'student' : 'fakir',
            party_name: '',
            reference_no: '',
            notes: '',
        });
        setOpen(kind);
    };
    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(ZisController.store.url(), {
            preserveScroll: true,
            onSuccess: () => setOpen(null),
        });
    };
    const submitCancel = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (cancelling) {
            cancelForm.post(ZisController.cancel.url(cancelling.id), {
                preserveScroll: true,
                onSuccess: () => setCancelling(null),
            });
        }
    };

    const isReceipt = open === 'receipt';
    const formBalance = balances[form.data.category] ?? 0;

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'date',
            label: 'Tanggal',
            className: 'whitespace-nowrap',
            render: (r) => (
                <div>
                    <DateText value={r.transaction_date} />
                    {r.reference_no && (
                        <div className="text-xs text-muted-foreground tabular-nums">
                            {r.reference_no}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'category',
            label: 'Kategori',
            render: (r) => (
                <div className="space-y-0.5">
                    <div className="font-medium">{r.category}</div>
                    <StatusBadge
                        variant={r.kind === 'receipt' ? 'success' : 'default'}
                    >
                        {r.kind === 'receipt' ? 'Diterima' : 'Disalurkan'}
                    </StatusBadge>
                </div>
            ),
        },
        {
            key: 'party',
            label: 'Muzakki / mustahik',
            render: (r) => (
                <div className="max-w-80 space-y-0.5">
                    <div className={cn(r.cancelled && 'line-through')}>
                        {r.party_name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {r.party_type}
                        {r.notes && ` · ${r.notes}`}
                    </div>
                    {r.cancelled && (
                        <StatusBadge variant="destructive">
                            Dibatalkan: {r.cancel_reason}
                        </StatusBadge>
                    )}
                </div>
            ),
        },
        {
            key: 'amount',
            label: 'Nominal',
            align: 'right',
            render: (r) => (
                <MoneyText
                    amount={r.amount}
                    className={cn(
                        'font-semibold',
                        r.kind === 'receipt' && 'text-success',
                        r.cancelled && 'text-muted-foreground line-through',
                    )}
                />
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-1">
                    <VoucherLink entryId={r.cash_entry_id} />
                    {r.cancelled ? null : (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                cancelForm.reset();
                                cancelForm.clearErrors();
                                setCancelling(r);
                            }}
                        >
                            <Ban className="size-3.5" />
                            Batalkan
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                {
                    title: 'Zakat & Infak (ZIS)',
                    href: ZisController.index.url(),
                },
            ]}
        >
            <Head title="Zakat & Infak (ZIS)" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={HandHeart}
                    accent="blue"
                    title="Zakat & Infak (ZIS)"
                    description="Dana amanah zakat, infaq, dan shodaqoh. Saldo dijaga per kategori: penyaluran tidak bisa melebihi saldo kategorinya, dan dana ZIS tidak bisa dipakai untuk belanja lain."
                    actions={
                        <>
                            <ExportButtons
                                pdfHref={`${ZisController.exportPdf.url()}?${exportQuery}`}
                                excelHref={`${ZisController.exportExcel.url()}?${exportQuery}`}
                            />
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => openForm('distribution')}
                            >
                                <ArrowUpCircle
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Salurkan
                            </Button>
                            <Button
                                type="button"
                                onClick={() => openForm('receipt')}
                            >
                                <ArrowDownCircle
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Terima dana
                            </Button>
                        </>
                    }
                />

                <section
                    aria-label="Saldo per kategori"
                    className="grid grid-cols-2 gap-3 @3xl:grid-cols-4"
                >
                    {categoryOptions.map((c) => (
                        <button
                            key={c.value}
                            type="button"
                            onClick={() =>
                                visit({
                                    category:
                                        filters.category === c.value
                                            ? null
                                            : c.value,
                                    page: 1,
                                })
                            }
                            aria-pressed={filters.category === c.value}
                            className={cn(
                                'rounded-xl border bg-card p-4 text-left shadow-xs transition-colors hover:border-primary/50',
                                filters.category === c.value
                                    ? 'border-primary ring-1 ring-primary'
                                    : 'border-border',
                            )}
                        >
                            <p className="text-xs text-muted-foreground">
                                Saldo {c.label}
                            </p>
                            <MoneyText
                                amount={balances[c.value] ?? 0}
                                className="mt-1 block text-xl font-semibold"
                            />
                        </button>
                    ))}
                </section>

                <p className="text-sm text-muted-foreground">
                    {periodLabel}: diterima{' '}
                    <MoneyText
                        amount={summary.in}
                        className="font-semibold text-success"
                    />
                    , disalurkan{' '}
                    <MoneyText
                        amount={summary.out}
                        className="font-semibold text-foreground"
                    />
                </p>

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
                                    () => visit({ page: 1 }, v),
                                    300,
                                );
                            }}
                            placeholder="Cari nama atau keterangan"
                            aria-label="Cari nama atau keterangan"
                            className="pl-9"
                        />
                    </div>
                    <PeriodFilter
                        value={filters}
                        options={periodOptions}
                        onChange={(c) => visit({ ...c, page: 1 })}
                    />
                    <Select
                        value={String(filters.unit)}
                        onValueChange={(v) => visit({ unit: v, page: 1 })}
                    >
                        <SelectTrigger
                            className="w-full @lg:w-52"
                            aria-label="Unit"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {unitOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={filters.kind ?? ALL}
                        onValueChange={(v) =>
                            visit({ kind: v === ALL ? null : v, page: 1 })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-44"
                            aria-label="Saring jenis transaksi"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua transaksi</SelectItem>
                            <SelectItem value="receipt">Penerimaan</SelectItem>
                            <SelectItem value="distribution">
                                Penyaluran
                            </SelectItem>
                        </SelectContent>
                    </Select>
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
                        title: 'Belum ada transaksi ZIS',
                        description:
                            'Tidak ada penerimaan atau penyaluran pada periode dan saringan ini.',
                    }}
                />
            </div>

            <FormDialog
                open={open !== null}
                onOpenChange={(o) => !o && setOpen(null)}
                title={isReceipt ? 'Terima dana ZIS' : 'Salurkan dana ZIS'}
                onSubmit={submit}
                processing={form.processing}
                submitLabel={
                    isReceipt ? 'Simpan penerimaan' : 'Simpan penyaluran'
                }
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="zis-category">Kategori</Label>
                        <Select
                            value={form.data.category}
                            onValueChange={(v) => form.setData('category', v)}
                        >
                            <SelectTrigger id="zis-category">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {categoryOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {!isReceipt && (
                            <p className="text-xs text-muted-foreground">
                                Saldo tersedia {formatRupiah(formBalance)}
                            </p>
                        )}
                        <InputError message={form.errors.category} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="zis-type">
                            {isReceipt ? 'Asal dana' : 'Golongan penerima'}
                        </Label>
                        <Select
                            value={form.data.party_type}
                            onValueChange={(v) => form.setData('party_type', v)}
                        >
                            <SelectTrigger id="zis-type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {(isReceipt
                                    ? donorOptions
                                    : recipientOptions
                                ).map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.party_type} />
                    </div>
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="zis-name">
                            {isReceipt
                                ? 'Nama muzakki / donatur'
                                : 'Nama penerima / kegiatan'}
                        </Label>
                        <Input
                            id="zis-name"
                            value={form.data.party_name}
                            onChange={(e) =>
                                form.setData('party_name', e.target.value)
                            }
                            maxLength={120}
                            required
                        />
                        <InputError message={form.errors.party_name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="zis-amount">Nominal (Rp)</Label>
                        <Input
                            id="zis-amount"
                            inputMode="numeric"
                            value={form.data.amount}
                            onChange={(e) =>
                                form.setData('amount', digits(e.target.value))
                            }
                            className="tabular-nums"
                            required
                        />
                        <InputError message={form.errors.amount} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="zis-date">Tanggal</Label>
                        <DateInput
                            id="zis-date"
                            value={form.data.transaction_date}
                            onChange={(e) =>
                                form.setData('transaction_date', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.transaction_date} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="zis-box">
                            {isReceipt ? 'Disimpan di' : 'Dibayar dari'}
                        </Label>
                        <Select
                            value={form.data.cash_box_id || undefined}
                            onValueChange={(v) =>
                                form.setData('cash_box_id', v)
                            }
                        >
                            <SelectTrigger id="zis-box">
                                <SelectValue placeholder="Pilih rekening" />
                            </SelectTrigger>
                            <SelectContent>
                                {availableBoxes.map((o) => (
                                    <SelectItem key={o.id} value={String(o.id)}>
                                        {o.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.cash_box_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="zis-ref">No. bukti / kuitansi</Label>
                        <Input
                            id="zis-ref"
                            value={form.data.reference_no}
                            onChange={(e) =>
                                form.setData('reference_no', e.target.value)
                            }
                            maxLength={50}
                        />
                    </div>
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="zis-notes">Keterangan (opsional)</Label>
                        <Input
                            id="zis-notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={200}
                        />
                        <InputError message={form.errors.unit_id} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={cancelling !== null}
                onOpenChange={(o) => !o && setCancelling(null)}
                title="Batalkan transaksi ZIS"
                description="Dibuat entri pembalik bertanggal hari ini. Penerimaan yang dananya sudah disalurkan tidak bisa dibatalkan."
                onSubmit={submitCancel}
                processing={cancelForm.processing}
                submitLabel="Batalkan transaksi"
            >
                <div className="grid gap-2">
                    <Label htmlFor="zis-reason">Alasan pembatalan</Label>
                    <Input
                        id="zis-reason"
                        value={cancelForm.data.reason}
                        onChange={(e) =>
                            cancelForm.setData('reason', e.target.value)
                        }
                        required
                    />
                    <InputError message={cancelForm.errors.reason} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

Zis.layout = (page: ReactNode) => page;
