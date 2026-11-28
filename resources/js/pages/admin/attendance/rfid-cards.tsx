import { Head, router, useForm } from '@inertiajs/react';
import { CreditCard, ShieldOff } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import AttendanceCardController from '@/actions/App/Http/Controllers/Admin/AttendanceCardController';
import StudentCardController from '@/actions/App/Http/Controllers/Admin/StudentCardController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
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

type StudentCardRow = {
    id: number;
    nis: string;
    nisn: string | null;
    name: string;
    unit_id: number;
    unit: string;
    classroom_name: string | null;
    card_kind: 'qr' | 'rfid' | null;
    card_kind_label: string | null;
    card_issued_at: string | null;
};

type Props = {
    students: PaginatedResource<StudentCardRow>;
    units: { id: number; code: string; name: string }[];
    classrooms: { id: number; unit_id: number; name: string }[];
    filters: {
        unit_id: number | null;
        classroom_id: number | null;
        card_status: string;
        search: string;
    };
};

const ALL_VALUE = 'semua';

export default function RfidCardsIndex({
    students,
    units,
    classrooms,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [registerTarget, setRegisterTarget] = useState<StudentCardRow | null>(
        null,
    );
    const [revokeTarget, setRevokeTarget] = useState<StudentCardRow | null>(
        null,
    );
    const [revoking, setRevoking] = useState(false);

    const form = useForm({ uid: '' });

    const applyFilters = (next: {
        unit_id?: number | null;
        classroom_id?: number | null;
        card_status?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextClass =
            next.classroom_id !== undefined
                ? next.classroom_id
                : filters.classroom_id;
        const nextStatus =
            next.card_status !== undefined
                ? next.card_status
                : filters.card_status;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            AttendanceCardController.rfid.url(),
            {
                unit_id: nextUnit ?? undefined,
                classroom_id: nextClass ?? undefined,
                card_status: nextStatus || undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openRegister = (student: StudentCardRow): void => {
        setRegisterTarget(student);
        form.clearErrors();
        form.setData('uid', '');
    };

    const submitRegister = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!registerTarget) {
            return;
        }

        form.post(StudentCardController.registerRfid.url(registerTarget.id), {
            preserveScroll: true,
            onSuccess: () => setRegisterTarget(null),
        });
    };

    const confirmRevoke = (): void => {
        if (!revokeTarget) {
            return;
        }

        router.delete(StudentCardController.revoke.url(revokeTarget.id), {
            preserveScroll: true,
            onStart: () => setRevoking(true),
            onFinish: () => {
                setRevoking(false);
                setRevokeTarget(null);
            },
        });
    };

    const columns: DataTableColumn<StudentCardRow>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        NIS {row.nis}
                        {row.nisn ? ` · NISN ${row.nisn}` : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'unit',
            label: 'Unit / Rombel',
            render: (row) => (
                <div className="text-sm">
                    <span className="font-medium">{row.unit}</span>
                    {row.classroom_name && (
                        <span className="text-muted-foreground">
                            {' '}
                            · {row.classroom_name}
                        </span>
                    )}
                </div>
            ),
        },
        {
            key: 'card',
            label: 'Status Kartu',
            align: 'center',
            render: (row) =>
                row.card_kind === 'rfid' ? (
                    <StatusBadge variant="success">
                        RFID ({row.card_issued_at})
                    </StatusBadge>
                ) : row.card_kind === 'qr' ? (
                    <StatusBadge variant="default">
                        QR ({row.card_issued_at})
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="muted">Belum ada</StatusBadge>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => (
                <div className="flex items-center justify-end gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant={row.card_kind ? 'outline' : 'default'}
                        onClick={() => openRegister(row)}
                    >
                        <CreditCard className="size-4" strokeWidth={1.75} />
                        {row.card_kind === 'rfid'
                            ? 'Ganti RFID'
                            : 'Aktifkan RFID'}
                    </Button>
                    {row.card_kind && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="text-destructive hover:text-destructive"
                            onClick={() => setRevokeTarget(row)}
                        >
                            <ShieldOff className="size-4" strokeWidth={1.75} />
                            Cabut
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Kartu RFID',
                    href: AttendanceCardController.rfid.url(),
                },
            ]}
        >
            <Head title="Kartu RFID" />

            <div className="space-y-6">
                <PageHeader
                    title="Kartu RFID"
                    description="Daftarkan atau ganti UID kartu RFID siswa untuk presensi gerbang dan transaksi kantin."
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
                                classroom_id: null,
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
                        value={
                            filters.classroom_id
                                ? String(filters.classroom_id)
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                classroom_id:
                                    value === ALL_VALUE ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger className="w-44">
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
                        value={filters.card_status || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                card_status: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="Semua status kartu" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            <SelectItem value="rfid">Sudah RFID</SelectItem>
                            <SelectItem value="qr">Kartu QR</SelectItem>
                            <SelectItem value="none">
                                Belum punya kartu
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
                            placeholder="Cari nama / NIS / NISN..."
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={students.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: students.meta.current_page,
                        lastPage: students.meta.last_page,
                        perPage: students.meta.per_page,
                        total: students.meta.total,
                        from: students.meta.from,
                        to: students.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Tidak ada siswa yang cocok',
                        description:
                            'Ubah saringan unit, rombel, atau kata kunci pencarian.',
                    }}
                />
            </div>

            <FormDialog
                open={registerTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRegisterTarget(null);
                    }
                }}
                title={
                    registerTarget
                        ? `Aktifkan Kartu RFID · ${registerTarget.name}`
                        : 'Aktifkan Kartu RFID'
                }
                description="Tempelkan kartu RFID pada pembaca atau ketik UID kartu. Kartu lama (jika ada) akan otomatis dinonaktifkan."
                submitLabel="Simpan kartu"
                onSubmit={submitRegister}
                processing={form.processing}
            >
                <div className="grid gap-2">
                    <Label htmlFor="rfid-uid">UID Kartu RFID</Label>
                    <Input
                        id="rfid-uid"
                        value={form.data.uid}
                        onChange={(e) => form.setData('uid', e.target.value)}
                        placeholder="Tempel kartu atau ketik UID..."
                        autoFocus
                        required
                        aria-invalid={Boolean(form.errors.uid)}
                    />
                    <InputError message={form.errors.uid} />
                </div>
            </FormDialog>

            <ConfirmDialog
                open={revokeTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRevokeTarget(null);
                    }
                }}
                title={
                    revokeTarget
                        ? `Cabut kartu aktif ${revokeTarget.name}?`
                        : 'Cabut kartu?'
                }
                description="Kartu yang dicabut tidak lagi dapat digunakan untuk scan gerbang maupun transaksi kantin."
                confirmLabel="Cabut kartu"
                variant="destructive"
                loading={revoking}
                onConfirm={confirmRevoke}
            />
        </StaffLayout>
    );
}

RfidCardsIndex.layout = (page: ReactNode) => page;
