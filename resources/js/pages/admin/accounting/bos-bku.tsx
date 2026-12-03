import { Head, useForm } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Ban,
    BookOpen,
    FileText,
    History,
    Landmark,
    PlusCircle,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import BosController from '@/actions/App/Http/Controllers/Admin/Accounting/BosController';
import type { BosScopeProps } from '@/components/accounting/bos-scope';
import {
    BosScope,
    SummaryTile,
    digits,
} from '@/components/accounting/bos-scope';
import { VoucherLink } from '@/components/accounting/voucher-link';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { ExportButtons } from '@/components/app/export-buttons';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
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

type Row = {
    id: number;
    entry_date: string;
    reference_no: string | null;
    description: string;
    counterparty: string | null;
    cash_box: 'cash' | 'bank';
    direction: 'in' | 'out';
    amount: number;
    running: number;
    is_reversal: boolean;
    reversal_reason: string | null;
    reversed_reason: string | null;
    expense_id: number | null;
};

type Activity = {
    id: number;
    name: string;
    left: number;
    received_date: string;
};

type CashBoxOption = {
    id: number;
    unit_id: number;
    kind: string;
    name: string;
    is_default: boolean;
};

type Props = BosScopeProps & {
    rows: Row[];
    summary: { opening: number; in: number; out: number; closing: number };
    activities: Activity[];
    cashBoxOptions: CashBoxOption[];
    today: string;
};

export default function BosBku(props: Props) {
    const { rows, summary, activities, cashBoxOptions, today, filters } = props;
    const [open, setOpen] = useState(false);
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const defaultCashBoxId = String(
        (
            cashBoxOptions.find((b) => b.is_default && b.kind === 'bank') ??
            cashBoxOptions[0]
        )?.id ?? '',
    );
    const blank = {
        bos_activity_id: '',
        spent_date: today,
        amount: '',
        cash_box_id: defaultCashBoxId,
        reference_no: '',
        vendor: '',
        description: '',
    };
    const form = useForm(blank);
    const cancelForm = useForm({ reason: '' });
    const selected = activities.find(
        (a) => String(a.id) === form.data.bos_activity_id,
    );
    const usable = activities.filter((a) => a.left > 0);
    const query = new URLSearchParams({
        unit: String(filters.unit),
        year: String(filters.year),
    }).toString();

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(BosController.storeExpense.url(), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };
    const submitCancel = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (cancelling?.expense_id) {
            cancelForm.post(
                BosController.cancelExpense.url(cancelling.expense_id),
                {
                    preserveScroll: true,
                    onSuccess: () => setCancelling(null),
                },
            );
        }
    };

    const struck = (r: Row) =>
        r.reversed_reason !== null && 'text-muted-foreground line-through';

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'date',
            label: 'Tanggal',
            className: 'whitespace-nowrap',
            render: (r) => (
                <div>
                    <DateText value={r.entry_date} />
                    {r.reference_no && (
                        <div className="text-xs text-muted-foreground tabular-nums">
                            {r.reference_no}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'desc',
            label: 'Uraian',
            render: (r) => (
                <div className="max-w-96 space-y-0.5">
                    <div className={cn(struck(r))}>{r.description}</div>
                    {r.counterparty && (
                        <div className="text-xs text-muted-foreground">
                            {r.counterparty}
                        </div>
                    )}
                    {r.reversed_reason && (
                        <StatusBadge variant="destructive">
                            Dibatalkan: {r.reversed_reason}
                        </StatusBadge>
                    )}
                    {r.is_reversal && (
                        <StatusBadge variant="muted">
                            Pembatalan: {r.reversal_reason}
                        </StatusBadge>
                    )}
                </div>
            ),
        },
        {
            key: 'in',
            label: 'Penerimaan',
            align: 'right',
            render: (r) =>
                r.direction === 'in' ? (
                    <MoneyText
                        amount={r.amount}
                        className={cn('text-success', struck(r))}
                    />
                ) : null,
        },
        {
            key: 'out',
            label: 'Pengeluaran',
            align: 'right',
            render: (r) =>
                r.direction === 'out' ? (
                    <MoneyText amount={r.amount} className={cn(struck(r))} />
                ) : null,
        },
        {
            key: 'running',
            label: 'Saldo',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => (
                <MoneyText amount={r.running} className="font-medium" />
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-1">
                    <VoucherLink entryId={r.id} />
                    {r.expense_id ? (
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
                    ) : null}
                </div>
            ),
        },
    ];

    const addButton =
        usable.length > 0 ? (
            <Button
                type="button"
                onClick={() => {
                    form.clearErrors();
                    form.setData({ ...blank });
                    setOpen(true);
                }}
            >
                <PlusCircle className="size-4" strokeWidth={1.75} />
                Catat belanja
            </Button>
        ) : undefined;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                { title: 'BKU BOS', href: BosController.bku.url() },
            ]}
        >
            <Head title="BKU BOS" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={BookOpen}
                    accent="blue"
                    title="BKU BOS"
                    description="Buku kas Dana BOS: penerimaan termin dan belanja per kegiatan RKAS dengan saldo berjalan. Setiap belanja juga tercatat di Buku Kas Umum."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <a
                                    href={`${BosController.spjPdf.url()}?${query}`}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <FileText
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Cetak SPJ K7
                                </a>
                            </Button>
                            <ExportButtons
                                pdfHref={`${BosController.bkuPdf.url()}?${query}`}
                                excelHref={`${BosController.bkuExcel.url()}?${query}`}
                            />
                            {addButton}
                        </>
                    }
                />

                <BosScope url={BosController.bku.url()} scope={props} />

                <section
                    aria-label="Ringkasan tahun anggaran"
                    className="grid grid-cols-2 gap-3 @3xl:grid-cols-4"
                >
                    <SummaryTile
                        icon={History}
                        accent="magenta"
                        label="Saldo awal tahun"
                        amount={summary.opening}
                    />
                    <SummaryTile
                        icon={ArrowDownLeft}
                        accent="teal"
                        label="Penerimaan"
                        amount={summary.in}
                        tone="text-success"
                    />
                    <SummaryTile
                        icon={ArrowUpRight}
                        accent="orange"
                        label="Pengeluaran"
                        amount={summary.out}
                    />
                    <SummaryTile
                        icon={Landmark}
                        accent="blue"
                        label="Saldo akhir"
                        amount={summary.closing}
                        hint={`Tahun anggaran ${filters.year}`}
                    />
                </section>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.id}
                    empty={{
                        title: 'Belum ada transaksi BOS',
                        description:
                            activities.length === 0
                                ? 'Catat dana BOS masuk, lalu susun kegiatan di RKAS BOS sebelum mencatat belanja.'
                                : `Belum ada transaksi pada tahun anggaran ${filters.year}.`,
                        action: addButton,
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Catat belanja BOS"
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Simpan belanja"
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="bb-activity">Kegiatan RKAS</Label>
                        <Select
                            value={form.data.bos_activity_id || undefined}
                            onValueChange={(v) =>
                                form.setData('bos_activity_id', v)
                            }
                        >
                            <SelectTrigger id="bb-activity">
                                <SelectValue placeholder="Pilih kegiatan" />
                            </SelectTrigger>
                            <SelectContent>
                                {usable.map((a) => (
                                    <SelectItem key={a.id} value={String(a.id)}>
                                        {a.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {selected && (
                            <p className="text-xs text-muted-foreground">
                                Sisa pagu {formatRupiah(selected.left)}
                            </p>
                        )}
                        <InputError message={form.errors.bos_activity_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bb-amount">Nominal (Rp)</Label>
                        <Input
                            id="bb-amount"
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
                        <Label htmlFor="bb-date">Tanggal belanja</Label>
                        <DateInput
                            id="bb-date"
                            value={form.data.spent_date}
                            onChange={(e) =>
                                form.setData('spent_date', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.spent_date} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bb-box">Dibayar dari</Label>
                        <Select
                            value={form.data.cash_box_id || undefined}
                            onValueChange={(v) =>
                                form.setData('cash_box_id', v)
                            }
                        >
                            <SelectTrigger id="bb-box">
                                <SelectValue placeholder="Pilih rekening" />
                            </SelectTrigger>
                            <SelectContent>
                                {cashBoxOptions.map((o) => (
                                    <SelectItem key={o.id} value={String(o.id)}>
                                        {o.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.cash_box_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bb-ref">No. bukti / kuitansi</Label>
                        <Input
                            id="bb-ref"
                            value={form.data.reference_no}
                            onChange={(e) =>
                                form.setData('reference_no', e.target.value)
                            }
                            maxLength={50}
                        />
                    </div>
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="bb-vendor">Toko / penerima</Label>
                        <Input
                            id="bb-vendor"
                            value={form.data.vendor}
                            onChange={(e) =>
                                form.setData('vendor', e.target.value)
                            }
                            maxLength={120}
                        />
                    </div>
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="bb-desc">Uraian belanja</Label>
                        <Input
                            id="bb-desc"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                            maxLength={200}
                            required
                        />
                        <InputError message={form.errors.description} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={cancelling !== null}
                onOpenChange={(o) => !o && setCancelling(null)}
                title="Batalkan belanja BOS"
                description="Dibuat entri pembalik bertanggal hari ini. Pagu kegiatan dan saldo Dana BOS kembali bertambah."
                onSubmit={submitCancel}
                processing={cancelForm.processing}
                submitLabel="Batalkan belanja"
            >
                <div className="grid gap-2">
                    <Label htmlFor="bb-reason">Alasan pembatalan</Label>
                    <Input
                        id="bb-reason"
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

BosBku.layout = (page: ReactNode) => page;
