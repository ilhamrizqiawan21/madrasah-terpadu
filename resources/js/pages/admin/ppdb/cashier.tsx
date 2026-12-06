import { Head, router, useForm } from '@inertiajs/react';
import { Receipt } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import PpdbEntrancePaymentController from '@/actions/App/Http/Controllers/Admin/PpdbEntrancePaymentController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { PpdbBillLines, type PpdbBillLine } from '@/components/ppdb/bill-lines';
import { StudentSearch } from '@/components/app/student-search';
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
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime, formatRupiah } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Option = { value: string; label: string };

type Unpaid = {
    id: number;
    unit_id: number;
    registration_number: string;
    name: string;
    wave: string;
    unit: string;
    fee: number;
};

type CashBoxOption = {
    id: number;
    unit_id: number;
    kind: string;
    name: string;
    is_default: boolean;
};

type Payment = {
    id: number;
    registration_number: string;
    name: string;
    wave: string;
    amount: number;
    paid_at: string | null;
    received_by: string | null;
    can_cancel: boolean;
};

type EntranceBillRow = {
    id: number;
    unit_id: number;
    unit: string;
    wave: string;
    registration_number: string;
    name: string;
    amount: number;
    lines: PpdbBillLine[];
    due_at: string;
    paid_at: string | null;
    is_overdue: boolean;
    has_final_date: boolean;
    payment_blocked_reason: string | null;
    late_approved_at: string | null;
    late_approval_reason: string | null;
};

type Props = {
    canManage?: boolean;
    unpaid: Unpaid[];
    payments: Payment[];
    entranceBills?: EntranceBillRow[];
    filters: { unit_id: number | null; search: string };
    units: Option[];
    cashBoxesByUnit: Record<number, CashBoxOption[]>;
};

export default function PpdbCashier({
    canManage = true,
    unpaid,
    payments,
    entranceBills = [],
    filters,
    units,
    cashBoxesByUnit,
}: Props) {
    const [payTarget, setPayTarget] = useState<Unpaid | null>(null);
    const [cancelTarget, setCancelTarget] = useState<Payment | null>(null);
    const [entrancePayTarget, setEntrancePayTarget] =
        useState<EntranceBillRow | null>(null);
    const [lateApproveTarget, setLateApproveTarget] =
        useState<EntranceBillRow | null>(null);
    const [cash, setCash] = useState('');
    const payForm = useForm({ cash_box_id: '' });
    const entrancePayForm = useForm({ cash_box_id: '' });
    const lateApproveForm = useForm({ reason: '' });
    const cancelForm = useForm({ reason: '' });
    const availableBoxes = payTarget
        ? (cashBoxesByUnit[payTarget.unit_id] ?? [])
        : [];
    const entranceBoxes = entrancePayTarget
        ? (cashBoxesByUnit[entrancePayTarget.unit_id] ?? [])
        : [];
    const selectedBox = availableBoxes.find(
        (b) => String(b.id) === payForm.data.cash_box_id,
    );

    const change =
        payTarget && cash !== '' ? Number(cash) - payTarget.fee : null;

    const pay = (e: FormEvent): void => {
        e.preventDefault();
        if (!payTarget) {
            return;
        }
        const id = payTarget.id;
        payForm.post(PpdbController.pay.url(id), {
            preserveScroll: true,
            onSuccess: () => {
                setPayTarget(null);
                window.open(PpdbController.receipt.url(id), '_blank');
            },
        });
    };

    const cancel = (e: FormEvent): void => {
        e.preventDefault();
        if (!cancelTarget) {
            return;
        }
        cancelForm.post(PpdbController.cancelPayment.url(cancelTarget.id), {
            preserveScroll: true,
            onSuccess: () => setCancelTarget(null),
        });
    };

    const payEntrance = (e: FormEvent): void => {
        e.preventDefault();
        if (!entrancePayTarget) {
            return;
        }
        entrancePayForm.post(
            PpdbEntrancePaymentController.pay.url(entrancePayTarget.id),
            {
                preserveScroll: true,
                onSuccess: () => setEntrancePayTarget(null),
            },
        );
    };

    const approveLate = (e: FormEvent): void => {
        e.preventDefault();
        if (!lateApproveTarget) {
            return;
        }
        lateApproveForm.post(
            PpdbEntrancePaymentController.approveLate.url(lateApproveTarget.id),
            {
                preserveScroll: true,
                onSuccess: () => setLateApproveTarget(null),
            },
        );
    };

    const entranceColumns: DataTableColumn<EntranceBillRow>[] = [
        {
            key: 'name',
            label: 'Calon siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.name}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {r.registration_number} · {r.wave}
                    </div>
                    <div className="mt-0.5 text-sm font-medium tabular-nums @2xl:hidden">
                        {formatRupiah(r.amount)}
                        <PpdbBillLines lines={r.lines} className="mt-1" />
                    </div>
                </div>
            ),
        },
        {
            key: 'amount',
            label: 'Total daftar ulang',
            align: 'right',
            className: 'hidden @2xl:table-cell tabular-nums',
            render: (r) => (
                <div>
                    {formatRupiah(r.amount)}
                    <PpdbBillLines lines={r.lines} className="mt-1" />
                </div>
            ),
        },
        {
            key: 'due_at',
            label: 'Batas bayar',
            className: 'hidden @3xl:table-cell',
            render: (r) => (
                <div className="space-y-1">
                    <div className="text-xs tabular-nums">
                        {formatDateTime(r.due_at)}
                    </div>
                    <StatusBadge
                        variant={
                            r.paid_at
                                ? 'success'
                                : r.is_overdue
                                  ? 'destructive'
                                  : 'attention'
                        }
                    >
                        {r.paid_at
                            ? 'Lunas'
                            : r.is_overdue
                              ? r.late_approved_at
                                  ? 'Terlambat (disetujui)'
                                  : 'Lewat tenggat'
                              : 'Belum bayar'}
                    </StatusBadge>
                </div>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) =>
                r.paid_at ? (
                    <div className="space-y-1">
                        <div className="@3xl:hidden">
                            <StatusBadge variant="success">Lunas</StatusBadge>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {formatDateTime(r.paid_at)}
                        </p>
                    </div>
                ) : r.payment_blocked_reason ? (
                    <p className="text-xs text-muted-foreground">
                        {r.payment_blocked_reason}
                    </p>
                ) : (
                    <div className="flex flex-wrap justify-center gap-1.5">
                        {r.is_overdue &&
                        !r.has_final_date &&
                        !r.late_approved_at ? (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    lateApproveForm.reset();
                                    lateApproveForm.clearErrors();
                                    setLateApproveTarget(r);
                                }}
                            >
                                Izinkan bayar terlambat
                            </Button>
                        ) : null}
                        <Button
                            size="sm"
                            disabled={
                                r.is_overdue &&
                                !r.has_final_date &&
                                !r.late_approved_at
                            }
                            onClick={() => {
                                const boxes = cashBoxesByUnit[r.unit_id] ?? [];
                                const def =
                                    boxes.find(
                                        (b) =>
                                            b.kind === 'cash' && b.is_default,
                                    ) ?? boxes[0];
                                entrancePayForm.clearErrors();
                                entrancePayForm.setData(
                                    'cash_box_id',
                                    def ? String(def.id) : '',
                                );
                                setEntrancePayTarget(r);
                            }}
                        >
                            Terima pembayaran
                        </Button>
                    </div>
                ),
        },
    ];

    const unpaidColumns: DataTableColumn<Unpaid>[] = [
        {
            key: 'name',
            label: 'Calon siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.name}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {r.registration_number} · {r.wave}
                    </div>
                    <div className="mt-0.5 text-sm font-medium tabular-nums @2xl:hidden">
                        {formatRupiah(r.fee)}
                    </div>
                </div>
            ),
        },
        {
            key: 'fee',
            label: 'Biaya formulir',
            align: 'right',
            className: 'hidden @2xl:table-cell tabular-nums',
            render: (r) => formatRupiah(r.fee),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <Button
                    size="sm"
                    onClick={() => {
                        payForm.clearErrors();
                        const boxes = cashBoxesByUnit[r.unit_id] ?? [];
                        const def =
                            boxes.find(
                                (b) => b.is_default && b.kind === 'cash',
                            ) ?? boxes[0];
                        payForm.setData(
                            'cash_box_id',
                            def ? String(def.id) : '',
                        );
                        setCash(String(r.fee));
                        setPayTarget(r);
                    }}
                >
                    Terima pembayaran
                </Button>
            ),
        },
    ];

    const paymentColumns: DataTableColumn<Payment>[] = [
        {
            key: 'paid_at',
            label: 'Waktu',
            className: 'hidden @2xl:table-cell tabular-nums whitespace-nowrap',
            render: (p) => (p.paid_at ? formatDateTime(p.paid_at) : '—'),
        },
        {
            key: 'name',
            label: 'Calon siswa',
            render: (p) => (
                <div>
                    <div className="font-medium">{p.name}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {p.registration_number} · {p.wave}
                    </div>
                    <div className="mt-0.5 text-sm font-medium tabular-nums @2xl:hidden">
                        {`${formatRupiah(p.amount)}${p.paid_at ? `, ${formatDateTime(p.paid_at)}` : ''}`}
                    </div>
                </div>
            ),
        },
        {
            key: 'amount',
            label: 'Nominal',
            align: 'right',
            className: 'hidden @2xl:table-cell tabular-nums',
            render: (p) => formatRupiah(p.amount),
        },
        {
            key: 'received_by',
            label: 'Kasir',
            className: 'hidden @2xl:table-cell',
            render: (p) => p.received_by ?? '—',
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (p) => (
                <div className="flex flex-col items-center justify-center gap-1 @2xl:flex-row">
                    <Button size="sm" variant="ghost" asChild>
                        <a
                            href={PpdbController.receipt.url(p.id)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Receipt className="size-4" strokeWidth={1.75} />
                            Kuitansi
                        </a>
                    </Button>
                    {canManage && p.can_cancel && (
                        <Button
                            size="sm"
                            variant="outline"
                            className="text-destructive hover:text-destructive"
                            onClick={() => {
                                cancelForm.reset();
                                cancelForm.clearErrors();
                                setCancelTarget(p);
                            }}
                        >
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
                { title: 'Beranda', href: dashboard() },
                { title: 'Pembayaran PPDB', href: PpdbController.cashier() },
            ]}
        >
            <Head title="Pembayaran PPDB" />

            <div className="@container space-y-6">
                <PageHeader
                    title="Pembayaran PPDB"
                    description="Terima biaya formulir dan tagihan daftar ulang. Setiap pembayaran otomatis tercatat di Buku Kas."
                />

                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <StudentSearch
                        placeholder="Cari nama atau nomor"
                        value={filters.search}
                        className="w-full sm:max-w-xs"
                    />
                    <FilterSelect
                        label="Saring unit"
                        all="Semua unit"
                        value={filters.unit_id ? String(filters.unit_id) : ''}
                        options={units}
                        onChange={(v) =>
                            router.get(
                                PpdbController.cashier.url(),
                                { unit_id: v, search: filters.search },
                                { preserveState: true, replace: true },
                            )
                        }
                    />
                </div>

                <section className="space-y-2">
                    <h2 className="text-base font-semibold">
                        Biaya formulir yang belum dibayar
                    </h2>
                    <DataTable
                        columns={unpaidColumns.filter(
                            (col) => canManage || col.key !== 'actions',
                        )}
                        data={unpaid}
                        rowKey={(r) => r.id}
                        empty={{
                            title: 'Tidak ada tagihan formulir',
                            description:
                                'Semua pendaftar yang cocok sudah lunas.',
                        }}
                    />
                </section>

                <section className="space-y-2">
                    <h2 className="text-base font-semibold">
                        Tagihan daftar ulang calon siswa yang lulus
                    </h2>
                    <DataTable
                        columns={entranceColumns.filter(
                            (col) => canManage || col.key !== 'actions',
                        )}
                        data={entranceBills}
                        rowKey={(r) => r.id}
                        empty={{
                            title: 'Belum ada tagihan daftar ulang',
                            description:
                                'Tagihan muncul setelah hasil seleksi diumumkan.',
                        }}
                    />
                </section>

                <section className="space-y-2">
                    <h2 className="text-base font-semibold">
                        Riwayat pembayaran formulir
                    </h2>
                    <DataTable
                        columns={paymentColumns}
                        data={payments}
                        rowKey={(p) => p.id}
                        empty={{
                            title: 'Belum ada pembayaran',
                            description:
                                'Pembayaran formulir akan tampil di sini.',
                        }}
                    />
                </section>
            </div>

            <FormDialog
                open={payTarget !== null}
                onOpenChange={(o) => !o && setPayTarget(null)}
                title={`Terima biaya formulir · ${payTarget?.name ?? ''}`}
                description={
                    payTarget
                        ? `${payTarget.registration_number} · ${payTarget.wave}`
                        : undefined
                }
                onSubmit={pay}
                processing={payForm.processing}
                submitLabel="Terima dan cetak kuitansi"
            >
                <div className="space-y-4">
                    <p className="text-2xl font-semibold tabular-nums">
                        {payTarget ? formatRupiah(payTarget.fee) : ''}
                    </p>
                    <div className="grid gap-1.5">
                        <Label htmlFor="pc-box">Diterima ke</Label>
                        <Select
                            value={payForm.data.cash_box_id || undefined}
                            onValueChange={(v) =>
                                payForm.setData('cash_box_id', v)
                            }
                        >
                            <SelectTrigger id="pc-box">
                                <SelectValue placeholder="Pilih rekening" />
                            </SelectTrigger>
                            <SelectContent>
                                {availableBoxes.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={payForm.errors.cash_box_id} />
                    </div>
                    {selectedBox?.kind === 'cash' && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="pc-cash">
                                Uang tunai diterima (Rp)
                            </Label>
                            <Input
                                id="pc-cash"
                                type="number"
                                min={0}
                                inputMode="numeric"
                                value={cash}
                                onChange={(e) => setCash(e.target.value)}
                            />
                            <p className="text-sm text-muted-foreground">
                                Kembalian:{' '}
                                <span className="font-semibold tabular-nums">
                                    {change === null
                                        ? '—'
                                        : change < 0
                                          ? `kurang ${formatRupiah(-change)}`
                                          : formatRupiah(change)}
                                </span>
                            </p>
                        </div>
                    )}
                </div>
            </FormDialog>

            <FormDialog
                open={cancelTarget !== null}
                onOpenChange={(o) => !o && setCancelTarget(null)}
                title={`Batalkan pembayaran · ${cancelTarget?.name ?? ''}`}
                description="Catatan di Buku Kas dikoreksi dan pendaftar kembali berstatus belum bayar."
                onSubmit={cancel}
                processing={cancelForm.processing}
                submitLabel="Batalkan pembayaran"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="pc-reason">Alasan pembatalan</Label>
                    <Textarea
                        id="pc-reason"
                        value={cancelForm.data.reason}
                        onChange={(e) =>
                            cancelForm.setData('reason', e.target.value)
                        }
                        maxLength={255}
                    />
                    <InputError message={cancelForm.errors.reason} />
                </div>
            </FormDialog>
            <FormDialog
                open={entrancePayTarget !== null}
                onOpenChange={(o) => !o && setEntrancePayTarget(null)}
                title={`Terima pembayaran daftar ulang · ${entrancePayTarget?.name ?? ''}`}
                description={
                    entrancePayTarget
                        ? `${entrancePayTarget.registration_number} · ${entrancePayTarget.wave}`
                        : undefined
                }
                onSubmit={payEntrance}
                processing={entrancePayForm.processing}
                submitLabel="Terima pembayaran"
            >
                <div className="space-y-4">
                    <p className="text-2xl font-semibold tabular-nums">
                        {entrancePayTarget
                            ? formatRupiah(entrancePayTarget.amount)
                            : ''}
                    </p>
                    <PpdbBillLines lines={entrancePayTarget?.lines} />
                    <div className="grid gap-1.5">
                        <Label htmlFor="pe-box">Diterima ke</Label>
                        <Select
                            value={
                                entrancePayForm.data.cash_box_id || undefined
                            }
                            onValueChange={(v) =>
                                entrancePayForm.setData('cash_box_id', v)
                            }
                        >
                            <SelectTrigger id="pe-box">
                                <SelectValue placeholder="Pilih rekening" />
                            </SelectTrigger>
                            <SelectContent>
                                {entranceBoxes.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={
                                entrancePayForm.errors.cash_box_id ??
                                (
                                    entrancePayForm.errors as Record<
                                        string,
                                        string
                                    >
                                ).bill
                            }
                        />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={lateApproveTarget !== null}
                onOpenChange={(o) => !o && setLateApproveTarget(null)}
                title={`Izinkan bayar terlambat · ${lateApproveTarget?.name ?? ''}`}
                description="Batas bayar sudah lewat. Tulis alasan panitia mengizinkan pembayaran."
                onSubmit={approveLate}
                processing={lateApproveForm.processing}
                submitLabel="Izinkan"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="pe-late-reason">Alasan</Label>
                    <Textarea
                        id="pe-late-reason"
                        value={lateApproveForm.data.reason}
                        onChange={(e) =>
                            lateApproveForm.setData('reason', e.target.value)
                        }
                        maxLength={1000}
                    />
                    <InputError message={lateApproveForm.errors.reason} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

PpdbCashier.layout = (page: ReactNode) => page;
