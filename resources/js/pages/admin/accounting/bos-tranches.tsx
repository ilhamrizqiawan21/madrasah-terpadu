import { Head, useForm } from '@inertiajs/react';
import {
    ArrowDownLeft,
    Ban,
    Landmark,
    PlusCircle,
    Target,
    TrendingUp,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import BosController from '@/actions/App/Http/Controllers/Admin/Accounting/BosController';
import type {
    BosScopeProps,
    BoxOption,
} from '@/components/accounting/bos-scope';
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

type Row = {
    id: number;
    name: string;
    fund_type: string;
    received_date: string;
    amount: number;
    cash_box: 'cash' | 'bank';
    reference_no: string | null;
    notes: string | null;
    budgeted: number;
    spent: number;
    cancelled: boolean;
    cancel_reason: string | null;
    can_cancel: boolean;
    cash_entry_id: number;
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
    summary: { received: number; budgeted: number; spent: number };
    cashBoxOptions: CashBoxOption[];
    fundTypeOptions: BoxOption[];
    today: string;
};

export default function BosTranches(props: Props) {
    const { rows, summary, cashBoxOptions, fundTypeOptions, today, filters } =
        props;
    const [open, setOpen] = useState(false);
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const defaultCashBoxId = String(
        (
            cashBoxOptions.find((b) => b.is_default && b.kind === 'bank') ??
            cashBoxOptions[0]
        )?.id ?? '',
    );
    const blank = {
        unit_id: String(filters.unit),
        fiscal_year: String(filters.year),
        fund_type: 'reguler',
        name: rows.some((r) => !r.cancelled)
            ? 'Tahap II (Jul–Des)'
            : 'Tahap I (Jan–Jun)',
        received_date: today,
        amount: '',
        cash_box_id: defaultCashBoxId,
        reference_no: '',
        notes: '',
    };
    const form = useForm(blank);
    const cancelForm = useForm({ reason: '' });

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(BosController.storeTranche.url(), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };
    const submitCancel = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (cancelling) {
            cancelForm.post(BosController.cancelTranche.url(cancelling.id), {
                preserveScroll: true,
                onSuccess: () => setCancelling(null),
            });
        }
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'name',
            label: 'Termin',
            render: (r) => (
                <div>
                    <div className="font-medium">
                        {r.name}
                        <span className="ml-1.5 text-xs font-normal text-muted-foreground">
                            {r.fund_type}
                        </span>
                    </div>
                    <div className="text-xs text-muted-foreground">
                        <DateText value={r.received_date} />
                        {r.reference_no && ` · Bukti ${r.reference_no}`}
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
            key: 'box',
            label: 'Rekening',
            className: 'hidden @3xl:table-cell',
            render: (r) => (r.cash_box === 'bank' ? 'Bank unit' : 'Kas tunai'),
        },
        {
            key: 'amount',
            label: 'Dana cair',
            align: 'right',
            render: (r) => (
                <MoneyText
                    amount={r.amount}
                    className={
                        r.cancelled
                            ? 'text-muted-foreground line-through'
                            : 'font-semibold'
                    }
                />
            ),
        },
        {
            key: 'budgeted',
            label: 'Sudah dianggarkan (RKAS)',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => <MoneyText amount={r.budgeted} />,
        },
        {
            key: 'spent',
            label: 'Realisasi',
            align: 'right',
            render: (r) => <MoneyText amount={r.spent} />,
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-1">
                    <VoucherLink entryId={r.cash_entry_id} />
                    {r.can_cancel ? (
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

    const addButton = (
        <Button
            type="button"
            onClick={() => {
                form.clearErrors();
                form.setData({ ...blank });
                setOpen(true);
            }}
        >
            <PlusCircle className="size-4" strokeWidth={1.75} />
            Catat dana masuk
        </Button>
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                {
                    title: 'Dana BOS Masuk',
                    href: BosController.tranches.url(),
                },
            ]}
        >
            <Head title="Dana BOS Masuk" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={Landmark}
                    accent="blue"
                    title="Dana BOS Masuk"
                    description="Catat setiap pencairan Dana BOS per termin. Dana langsung tercatat di Buku Kas Umum dan menjadi batas anggaran RKAS termin itu."
                    actions={
                        <>
                            <ExportButtons
                                pdfHref={`${BosController.tranchesPdf.url()}?unit=${filters.unit}&year=${filters.year}`}
                            />
                            {addButton}
                        </>
                    }
                />

                <BosScope url={BosController.tranches.url()} scope={props} />

                <section
                    aria-label="Ringkasan tahun anggaran"
                    className="grid grid-cols-2 gap-3 @3xl:grid-cols-4"
                >
                    <SummaryTile
                        icon={ArrowDownLeft}
                        accent="teal"
                        label="Dana diterima"
                        amount={summary.received}
                        hint={`Tahun anggaran ${filters.year}`}
                        tone="text-success"
                    />
                    <SummaryTile
                        icon={Target}
                        accent="violet"
                        label="Sudah dianggarkan"
                        amount={summary.budgeted}
                    />
                    <SummaryTile
                        label="Belum dianggarkan"
                        amount={summary.received - summary.budgeted}
                        tone={
                            summary.received - summary.budgeted > 0
                                ? 'text-warning'
                                : undefined
                        }
                    />
                    <SummaryTile
                        icon={TrendingUp}
                        accent="teal"
                        label="Realisasi"
                        amount={summary.spent}
                    />
                </section>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.id}
                    empty={{
                        title: 'Belum ada dana BOS masuk',
                        description: `Belum ada termin tercatat untuk tahun anggaran ${filters.year}.`,
                        action: addButton,
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Catat dana BOS masuk"
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Simpan dana masuk"
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="bt-type">Jenis dana BOS</Label>
                        <Select
                            value={form.data.fund_type}
                            onValueChange={(v) => form.setData('fund_type', v)}
                        >
                            <SelectTrigger id="bt-type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {fundTypeOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.fund_type} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bt-name">Tahap / termin</Label>
                        <Input
                            id="bt-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            maxLength={60}
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bt-year">Tahun anggaran</Label>
                        <Input
                            id="bt-year"
                            inputMode="numeric"
                            value={form.data.fiscal_year}
                            onChange={(e) =>
                                form.setData(
                                    'fiscal_year',
                                    e.target.value
                                        .replace(/\D/g, '')
                                        .slice(0, 4),
                                )
                            }
                            className="tabular-nums"
                            required
                        />
                        <InputError message={form.errors.fiscal_year} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bt-amount">Nominal cair (Rp)</Label>
                        <Input
                            id="bt-amount"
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
                        <Label htmlFor="bt-date">Tanggal cair</Label>
                        <DateInput
                            id="bt-date"
                            value={form.data.received_date}
                            onChange={(e) =>
                                form.setData('received_date', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.received_date} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bt-box">Rekening penampung</Label>
                        <Select
                            value={form.data.cash_box_id || undefined}
                            onValueChange={(v) =>
                                form.setData('cash_box_id', v)
                            }
                        >
                            <SelectTrigger id="bt-box">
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
                        <Label htmlFor="bt-ref">
                            No. bukti / rekening koran
                        </Label>
                        <Input
                            id="bt-ref"
                            value={form.data.reference_no}
                            onChange={(e) =>
                                form.setData('reference_no', e.target.value)
                            }
                            maxLength={50}
                        />
                    </div>
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="bt-notes">Keterangan (opsional)</Label>
                        <Input
                            id="bt-notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={255}
                        />
                        <InputError message={form.errors.unit_id} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={cancelling !== null}
                onOpenChange={(o) => !o && setCancelling(null)}
                title={`Batalkan ${cancelling?.name ?? 'termin'}`}
                description="Dibuat entri pembalik di Buku Kas Umum bertanggal hari ini. Hanya bisa selama termin belum punya kegiatan RKAS."
                onSubmit={submitCancel}
                processing={cancelForm.processing}
                submitLabel="Batalkan termin"
            >
                <div className="grid gap-2">
                    <Label htmlFor="bt-reason">Alasan pembatalan</Label>
                    <Input
                        id="bt-reason"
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

BosTranches.layout = (page: ReactNode) => page;
