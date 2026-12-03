import { Head, router, useForm } from '@inertiajs/react';
import { Receipt } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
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

type Props = {
    unpaid: Unpaid[];
    payments: Payment[];
    filters: { unit_id: number | null; search: string };
    units: Option[];
    cashBoxesByUnit: Record<number, CashBoxOption[]>;
};

export default function PpdbCashier({
    unpaid,
    payments,
    filters,
    units,
    cashBoxesByUnit,
}: Props) {
    const [payTarget, setPayTarget] = useState<Unpaid | null>(null);
    const [cancelTarget, setCancelTarget] = useState<Payment | null>(null);
    const [cash, setCash] = useState('');
    const payForm = useForm({ cash_box_id: '' });
    const cancelForm = useForm({ reason: '' });
    const availableBoxes = payTarget
        ? (cashBoxesByUnit[payTarget.unit_id] ?? [])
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

    const unpaidColumns: DataTableColumn<Unpaid>[] = [
        {
            key: 'name',
            label: 'Calon siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.name}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {r.registration_number} · {r.unit} · {r.wave}
                    </div>
                </div>
            ),
        },
        {
            key: 'fee',
            label: 'Biaya formulir',
            align: 'right',
            className: 'tabular-nums',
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
            className: 'tabular-nums whitespace-nowrap',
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
                </div>
            ),
        },
        {
            key: 'amount',
            label: 'Nominal',
            align: 'right',
            className: 'tabular-nums',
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
                <div className="flex justify-end gap-2">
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
                    {p.can_cancel && (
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
                { title: 'Kasir PPDB', href: PpdbController.cashier() },
            ]}
        >
            <Head title="Kasir PPDB" />

            <div className="@container space-y-6">
                <PageHeader
                    title="Kasir PPDB"
                    description="Terima biaya formulir pendaftaran. Setiap pembayaran tercatat otomatis di Buku Kas Umum unit dan punya kuitansi."
                />

                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <StudentSearch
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
                    <h2 className="text-sm font-semibold">
                        Belum bayar formulir
                    </h2>
                    <DataTable
                        columns={unpaidColumns}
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
                    <h2 className="text-sm font-semibold">
                        Pembayaran terakhir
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
                submitLabel="Proses lunas & cetak kuitansi"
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
                description="Uang yang dicatat dibalik dengan entri koreksi di Buku Kas. Pendaftar kembali berstatus belum bayar."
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
        </StaffLayout>
    );
}

PpdbCashier.layout = (page: ReactNode) => page;
