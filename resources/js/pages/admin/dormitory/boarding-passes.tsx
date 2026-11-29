import { Head, router, useForm } from '@inertiajs/react';
import { Check, Plus, Printer, X } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import BoardingPassController from '@/actions/App/Http/Controllers/Admin/BoardingPassController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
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
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type PassRow = {
    id: number;
    unit_id: number;
    unit: string;
    student_id: number;
    student_name: string;
    student_nis: string;
    token: string;
    reason: string;
    pickup_name: string;
    pickup_relation: string | null;
    departure_date: string;
    expected_return_date: string;
    returned_at: string | null;
    status: string;
    status_label: string;
    notes: string | null;
};

type Props = {
    passes: PaginatedResource<PassRow>;
    units: { id: number; code: string; name: string }[];
    students: { id: number; label: string }[];
    today: string;
    filters: {
        unit_id: number | null;
        status: string;
        search: string;
    };
};

const ALL_VALUE = 'semua';

export default function BoardingPassesIndex({
    passes,
    units,
    students,
    today,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [createOpen, setCreateOpen] = useState(false);
    const [returnTarget, setReturnTarget] = useState<PassRow | null>(null);
    const [cancelTarget, setCancelTarget] = useState<PassRow | null>(null);
    const [acting, setActing] = useState(false);

    const form = useForm({
        student_id: students[0] ? String(students[0].id) : '',
        reason: '',
        pickup_name: '',
        pickup_relation: '',
        departure_date: today,
        expected_return_date: today,
        notes: '',
    });

    const applyFilters = (next: {
        unit_id?: number | null;
        status?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextStatus =
            next.status !== undefined ? next.status : filters.status;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            BoardingPassController.index.url(),
            {
                unit_id: nextUnit ?? undefined,
                status: nextStatus || undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const submitCreate = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.post(BoardingPassController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                form.reset('reason', 'pickup_name', 'pickup_relation', 'notes');
            },
        });
    };

    const confirmReturn = (): void => {
        if (!returnTarget) {
            return;
        }

        router.post(
            BoardingPassController.markReturned.url(returnTarget.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setActing(true),
                onFinish: () => {
                    setActing(false);
                    setReturnTarget(null);
                },
            },
        );
    };

    const confirmCancel = (): void => {
        if (!cancelTarget) {
            return;
        }

        router.post(
            BoardingPassController.cancel.url(cancelTarget.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setActing(true),
                onFinish: () => {
                    setActing(false);
                    setCancelTarget(null);
                },
            },
        );
    };

    const columns: DataTableColumn<PassRow>[] = [
        {
            key: 'student',
            label: 'Santri',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.student_name}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {row.unit} · NIS {row.student_nis}
                    </div>
                    <div className="font-mono text-xs text-muted-foreground">
                        {row.token}
                    </div>
                </div>
            ),
        },
        {
            key: 'reason',
            label: 'Keperluan & Penjemput',
            render: (row) => (
                <div className="text-sm">
                    <div className="font-medium">{row.reason}</div>
                    <div className="text-xs text-muted-foreground">
                        Penjemput: {row.pickup_name}
                        {row.pickup_relation ? ` (${row.pickup_relation})` : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'dates',
            label: 'Jadwal Pulang',
            render: (row) => (
                <div className="text-sm tabular-nums">
                    <div>
                        Pulang: <DateText value={row.departure_date} />
                    </div>
                    <div className="text-xs text-muted-foreground">
                        Kembali: <DateText value={row.expected_return_date} />
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) =>
                row.status === 'returned' ? (
                    <StatusBadge variant="success">
                        Kembali ({row.returned_at})
                    </StatusBadge>
                ) : row.status === 'out' ? (
                    <StatusBadge variant="warning">Sedang Pulang</StatusBadge>
                ) : (
                    <StatusBadge variant="muted">Dibatalkan</StatusBadge>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) =>
                row.status === 'out' ? (
                    <div className="flex items-center justify-end gap-2">
                        <Button type="button" size="sm" variant="ghost" asChild>
                            <a
                                href={BoardingPassController.pdf.url(row.id)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Cetak
                            </a>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="soft"
                            onClick={() => setReturnTarget(row)}
                        >
                            <Check className="size-4" strokeWidth={1.75} />
                            Sudah Kembali
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="text-destructive hover:text-destructive"
                            onClick={() => setCancelTarget(row)}
                        >
                            <X className="size-4" strokeWidth={1.75} />
                            Batalkan
                        </Button>
                    </div>
                ) : (
                    <span className="text-xs text-muted-foreground">—</span>
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Izin Pulang Asrama',
                    href: BoardingPassController.index.url(),
                },
            ]}
        >
            <Head title="Izin Pulang Asrama" />

            <div className="space-y-6">
                <PageHeader
                    title="Izin Pulang Asrama"
                    description="Catat perizinan pulang santri asrama, penjemput, dan pantau kepulangan."
                    actions={
                        <Button
                            type="button"
                            onClick={() => {
                                form.clearErrors();
                                setCreateOpen(true);
                            }}
                        >
                            <Plus className="size-4" strokeWidth={1.75} />
                            Buat Izin Pulang
                        </Button>
                    }
                />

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
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="Semua status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            <SelectItem value="out">Sedang Pulang</SelectItem>
                            <SelectItem value="returned">
                                Sudah Kembali
                            </SelectItem>
                            <SelectItem value="cancelled">
                                Dibatalkan
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <form
                        className="flex flex-1 items-center gap-2 sm:max-w-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari santri, penjemput, atau kode IZN-…"
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={passes.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: passes.meta.current_page,
                        lastPage: passes.meta.last_page,
                        perPage: passes.meta.per_page,
                        total: passes.meta.total,
                        from: passes.meta.from,
                        to: passes.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada izin pulang',
                        description:
                            'Catat izin pulang santri asrama ketika santri dijemput wali.',
                    }}
                />
            </div>

            <FormDialog
                open={createOpen}
                onOpenChange={setCreateOpen}
                title="Buat Izin Pulang Asrama"
                submitLabel="Simpan izin"
                onSubmit={submitCreate}
                processing={form.processing}
            >
                <div className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="bp-student">Santri</Label>
                        <Select
                            value={form.data.student_id}
                            onValueChange={(value) =>
                                form.setData('student_id', value)
                            }
                        >
                            <SelectTrigger id="bp-student">
                                <SelectValue placeholder="Pilih santri" />
                            </SelectTrigger>
                            <SelectContent>
                                {students.map((s) => (
                                    <SelectItem key={s.id} value={String(s.id)}>
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.student_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="bp-reason">Keperluan pulang</Label>
                        <Input
                            id="bp-reason"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.reason} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="bp-pickup">Nama penjemput</Label>
                            <Input
                                id="bp-pickup"
                                value={form.data.pickup_name}
                                onChange={(e) =>
                                    form.setData('pickup_name', e.target.value)
                                }
                                required
                            />
                            <InputError message={form.errors.pickup_name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="bp-relation">
                                Hubungan (opsional)
                            </Label>
                            <Input
                                id="bp-relation"
                                value={form.data.pickup_relation}
                                onChange={(e) =>
                                    form.setData(
                                        'pickup_relation',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ayah / Ibu / Kakak"
                            />
                            <InputError message={form.errors.pickup_relation} />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="bp-depart">Tanggal pulang</Label>
                            <DateInput
                                id="bp-depart"
                                value={form.data.departure_date}
                                onChange={(e) =>
                                    form.setData(
                                        'departure_date',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError message={form.errors.departure_date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="bp-return">Rencana kembali</Label>
                            <DateInput
                                id="bp-return"
                                value={form.data.expected_return_date}
                                onChange={(e) =>
                                    form.setData(
                                        'expected_return_date',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={form.errors.expected_return_date}
                            />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="bp-notes">Catatan (opsional)</Label>
                        <Input
                            id="bp-notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                        />
                        <InputError message={form.errors.notes} />
                    </div>
                </div>
            </FormDialog>

            <ConfirmDialog
                open={returnTarget !== null}
                onOpenChange={(open) => !open && setReturnTarget(null)}
                title={
                    returnTarget
                        ? `Tandai ${returnTarget.student_name} sudah kembali?`
                        : 'Tandai kembali?'
                }
                description="Status izin pulang akan diubah menjadi Sudah Kembali dengan waktu saat ini."
                confirmLabel="Sudah kembali"
                loading={acting}
                onConfirm={confirmReturn}
            />

            <ConfirmDialog
                open={cancelTarget !== null}
                onOpenChange={(open) => !open && setCancelTarget(null)}
                title={
                    cancelTarget
                        ? `Batalkan izin pulang ${cancelTarget.student_name}?`
                        : 'Batalkan izin?'
                }
                description="Izin pulang yang dibatalkan tidak bisa dibuka kembali."
                confirmLabel="Batalkan izin"
                variant="destructive"
                loading={acting}
                onConfirm={confirmCancel}
            />
        </StaffLayout>
    );
}

BoardingPassesIndex.layout = (page: ReactNode) => page;
