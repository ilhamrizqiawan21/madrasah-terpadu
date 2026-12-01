import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2, UserPlus, X } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import TransportRouteController from '@/actions/App/Http/Controllers/Admin/TransportRouteController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { TimeInput } from '@/components/app/time-input';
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
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type PassengerRow = {
    id: number;
    student_name: string;
    student_nis: string;
    pickup_point: string | null;
};

type RouteRow = {
    id: number;
    unit_id: number;
    unit: string;
    vehicle_id: number | null;
    vehicle_label: string | null;
    capacity: number | null;
    name: string;
    pickup_area: string;
    departure_time: string;
    return_time: string | null;
    monthly_fee: number;
    is_active: boolean;
    passengers: PassengerRow[];
};

type Props = {
    routes: PaginatedResource<RouteRow>;
    units: { id: number; code: string; name: string }[];
    vehicles: { id: number; label: string }[];
    students: {
        id: number;
        unit_id: number;
        label: string;
        classroom: string | null;
    }[];
    filters: { unit_id: number | null; search: string };
};

const ALL_VALUE = 'semua';
const NO_VEHICLE = 'none';

export default function TransportRoutesIndex({
    routes,
    units,
    vehicles,
    students,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [routeDialogOpen, setRouteDialogOpen] = useState(false);
    const [editing, setEditing] = useState<RouteRow | null>(null);
    const [removingPassenger, setRemovingPassenger] = useState<{
        id: number;
        name: string;
        route: string;
    } | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<RouteRow | null>(null);
    const [passengerRoute, setPassengerRoute] = useState<RouteRow | null>(null);
    const [deleting, setDeleting] = useState(false);

    const routeForm = useForm({
        unit_id: String(units[0]?.id ?? ''),
        vehicle_id: '',
        name: '',
        pickup_area: '',
        departure_time: '06:00',
        return_time: '14:00',
        monthly_fee: '0',
    });

    const passengerForm = useForm({
        student_ids: [] as number[],
        pickup_point: '',
    });
    const [classFilter, setClassFilter] = useState('');
    const [studentSearch, setStudentSearch] = useState('');
    const candidates = students.filter(
        (s) =>
            passengerRoute !== null &&
            s.unit_id === passengerRoute.unit_id &&
            (classFilter === '' || s.classroom === classFilter) &&
            (studentSearch === '' ||
                s.label.toLowerCase().includes(studentSearch.toLowerCase())),
    );
    const classOptions = Array.from(
        new Set(
            students
                .filter((s) => s.unit_id === passengerRoute?.unit_id)
                .map((s) => s.classroom)
                .filter((c): c is string => c !== null),
        ),
    ).sort();
    const toggleStudent = (id: number, on: boolean): void => {
        const set = new Set(passengerForm.data.student_ids);
        if (on) {
            set.add(id);
        } else {
            set.delete(id);
        }
        passengerForm.setData('student_ids', Array.from(set));
    };

    const applyFilters = (next: {
        unit_id?: number | null;
        search?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            TransportRouteController.index.url(),
            {
                unit_id: nextUnit ?? undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openCreate = (): void => {
        setEditing(null);
        routeForm.clearErrors();
        routeForm.setData({
            unit_id: String(units[0]?.id ?? ''),
            vehicle_id: '',
            name: '',
            pickup_area: '',
            departure_time: '06:00',
            return_time: '14:00',
            monthly_fee: '0',
        });
        setRouteDialogOpen(true);
    };

    const openEdit = (row: RouteRow): void => {
        setEditing(row);
        routeForm.clearErrors();
        routeForm.setData({
            unit_id: String(row.unit_id),
            vehicle_id: row.vehicle_id ? String(row.vehicle_id) : '',
            name: row.name,
            pickup_area: row.pickup_area,
            departure_time: row.departure_time,
            return_time: row.return_time ?? '',
            monthly_fee: String(row.monthly_fee),
        });
        setRouteDialogOpen(true);
    };

    const submitRoute = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => setRouteDialogOpen(false),
        };
        if (editing) {
            routeForm.put(
                TransportRouteController.update.url(editing.id),
                opts,
            );
        } else {
            routeForm.post(TransportRouteController.store.url(), opts);
        }
    };

    const submitPassenger = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!passengerRoute) {
            return;
        }

        passengerForm.post(
            TransportRouteController.addPassenger.url(passengerRoute.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPassengerRoute(null);
                    passengerForm.reset();
                },
            },
        );
    };

    const confirmDelete = (): void => {
        if (!deleteTarget) {
            return;
        }

        router.delete(TransportRouteController.destroy.url(deleteTarget.id), {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    const columns: DataTableColumn<RouteRow>[] = [
        {
            key: 'route',
            label: 'Rute & Armada',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.unit} · {row.pickup_area}
                        {row.vehicle_label ? ` · ${row.vehicle_label}` : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'schedule',
            label: 'Jadwal',
            className: 'tabular-nums',
            render: (row) =>
                `${row.departure_time.replace(':', '.')}${row.return_time ? ` / ${row.return_time.replace(':', '.')}` : ''}`,
        },
        {
            key: 'fee',
            label: 'Biaya/Bln',
            align: 'right',
            render: (row) => <MoneyText amount={row.monthly_fee} />,
        },
        {
            key: 'passengers',
            label: 'Peserta',
            render: (row) => (
                <div className="space-y-1">
                    <StatusBadge variant="muted">
                        {row.passengers.length}
                        {row.capacity ? ` / ${row.capacity}` : ''} siswa
                    </StatusBadge>
                    {row.passengers.length > 0 && (
                        <div className="flex flex-wrap gap-1">
                            {row.passengers.map((p) => (
                                <span
                                    key={p.id}
                                    className="inline-flex items-center gap-1 rounded bg-muted px-1.5 py-0.5 text-xs"
                                >
                                    {p.student_name}
                                    <button
                                        type="button"
                                        aria-label={`Keluarkan ${p.student_name}`}
                                        title={`Keluarkan ${p.student_name}`}
                                        className="-m-1 rounded p-1 text-muted-foreground hover:text-destructive focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        onClick={() =>
                                            setRemovingPassenger({
                                                id: p.id,
                                                name: p.student_name,
                                                route: row.name,
                                            })
                                        }
                                    >
                                        <X className="size-3" />
                                    </button>
                                </span>
                            ))}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => (
                <div className="flex items-center justify-end gap-1">
                    <Button
                        type="button"
                        size="sm"
                        variant="soft"
                        onClick={() => {
                            passengerForm.clearErrors();
                            passengerForm.reset();
                            setClassFilter('');
                            setStudentSearch('');
                            setPassengerRoute(row);
                        }}
                    >
                        <UserPlus className="size-4" strokeWidth={1.75} />
                        Peserta
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`Ubah ${row.name}`}
                        onClick={() => openEdit(row)}
                    >
                        <Pencil className="size-4" />
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`Hapus ${row.name}`}
                        className="text-destructive hover:text-destructive"
                        onClick={() => setDeleteTarget(row)}
                    >
                        <Trash2 className="size-4" />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Rute Antar-Jemput',
                    href: TransportRouteController.index.url(),
                },
            ]}
        >
            <Head title="Rute Antar-Jemput" />

            <div className="space-y-6">
                <PageHeader
                    title="Rute Antar-Jemput"
                    description="Kelola rute antar-jemput, jadwal keberangkatan, dan siswa peserta."
                    actions={
                        <Button type="button" onClick={openCreate}>
                            <Plus className="size-4" strokeWidth={1.75} />
                            Tambah Rute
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
                            placeholder="Cari nama rute / wilayah..."
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={routes.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: routes.meta.current_page,
                        lastPage: routes.meta.last_page,
                        perPage: routes.meta.per_page,
                        total: routes.meta.total,
                        from: routes.meta.from,
                        to: routes.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada rute antar-jemput',
                        description:
                            'Tambahkan rute antar-jemput untuk mendaftarkan siswa peserta.',
                    }}
                />
            </div>

            <FormDialog
                open={routeDialogOpen}
                onOpenChange={setRouteDialogOpen}
                title={editing ? `Ubah Rute · ${editing.name}` : 'Tambah Rute'}
                onSubmit={submitRoute}
                processing={routeForm.processing}
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="tr-unit">Unit</Label>
                            <Select
                                value={routeForm.data.unit_id}
                                onValueChange={(v) =>
                                    routeForm.setData('unit_id', v)
                                }
                            >
                                <SelectTrigger id="tr-unit">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {units.map((u) => (
                                        <SelectItem
                                            key={u.id}
                                            value={String(u.id)}
                                        >
                                            {u.code} — {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={routeForm.errors.unit_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="tr-vehicle">
                                Kendaraan (opsional)
                            </Label>
                            <Select
                                value={routeForm.data.vehicle_id || NO_VEHICLE}
                                onValueChange={(v) =>
                                    routeForm.setData(
                                        'vehicle_id',
                                        v === NO_VEHICLE ? '' : v,
                                    )
                                }
                            >
                                <SelectTrigger id="tr-vehicle">
                                    <SelectValue placeholder="Pilih kendaraan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NO_VEHICLE}>
                                        Belum ditentukan
                                    </SelectItem>
                                    {vehicles.map((v) => (
                                        <SelectItem
                                            key={v.id}
                                            value={String(v.id)}
                                        >
                                            {v.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={routeForm.errors.vehicle_id} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="tr-name">Nama rute</Label>
                        <Input
                            id="tr-name"
                            value={routeForm.data.name}
                            onChange={(e) =>
                                routeForm.setData('name', e.target.value)
                            }
                            required
                        />
                        <InputError message={routeForm.errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="tr-area">Wilayah jemput</Label>
                        <Input
                            id="tr-area"
                            value={routeForm.data.pickup_area}
                            onChange={(e) =>
                                routeForm.setData('pickup_area', e.target.value)
                            }
                            required
                        />
                        <InputError message={routeForm.errors.pickup_area} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="tr-depart">Jam berangkat</Label>
                            <TimeInput
                                id="tr-depart"
                                value={routeForm.data.departure_time}
                                onChange={(v) =>
                                    routeForm.setData('departure_time', v)
                                }
                                required
                            />
                            <InputError
                                message={routeForm.errors.departure_time}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="tr-return">
                                Jam pulang (opsional)
                            </Label>
                            <TimeInput
                                id="tr-return"
                                value={routeForm.data.return_time}
                                onChange={(v) =>
                                    routeForm.setData('return_time', v)
                                }
                            />
                            <InputError
                                message={routeForm.errors.return_time}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="tr-fee">Biaya/bulan (Rp)</Label>
                            <Input
                                id="tr-fee"
                                type="number"
                                min={0}
                                value={routeForm.data.monthly_fee}
                                onChange={(e) =>
                                    routeForm.setData(
                                        'monthly_fee',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={routeForm.errors.monthly_fee}
                            />
                        </div>
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={passengerRoute !== null}
                onOpenChange={(open) => !open && setPassengerRoute(null)}
                title={
                    passengerRoute
                        ? `Tambah Peserta · ${passengerRoute.name}`
                        : 'Tambah Peserta'
                }
                submitLabel={`Daftarkan ${passengerForm.data.student_ids.length} siswa`}
                onSubmit={submitPassenger}
                processing={passengerForm.processing}
            >
                <div className="space-y-4">
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Select
                            value={classFilter || 'all'}
                            onValueChange={(v) =>
                                setClassFilter(v === 'all' ? '' : v)
                            }
                        >
                            <SelectTrigger aria-label="Saring rombel">
                                <SelectValue placeholder="Semua rombel" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Semua rombel
                                </SelectItem>
                                {classOptions.map((c) => (
                                    <SelectItem key={c} value={c}>
                                        {c}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Input
                            value={studentSearch}
                            onChange={(e) => setStudentSearch(e.target.value)}
                            placeholder="Cari nama atau NIS"
                            aria-label="Cari siswa"
                        />
                    </div>
                    <div className="grid gap-2">
                        <div className="flex items-center justify-between text-sm">
                            <span className="font-medium">
                                {passengerForm.data.student_ids.length} siswa
                                dicentang
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    passengerForm.setData(
                                        'student_ids',
                                        Array.from(
                                            new Set([
                                                ...passengerForm.data
                                                    .student_ids,
                                                ...candidates.map((c) => c.id),
                                            ]),
                                        ),
                                    )
                                }
                                disabled={candidates.length === 0}
                            >
                                Centang semua terfilter
                            </Button>
                        </div>
                        <ul className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border">
                            {candidates.length === 0 ? (
                                <li className="px-3 py-3 text-sm text-muted-foreground">
                                    Tidak ada siswa yang cocok di unit rute ini.
                                </li>
                            ) : (
                                candidates.map((st) => (
                                    <li key={st.id}>
                                        <label className="flex items-center gap-3 px-3 py-2 text-sm">
                                            <Checkbox
                                                checked={passengerForm.data.student_ids.includes(
                                                    st.id,
                                                )}
                                                onCheckedChange={(c) =>
                                                    toggleStudent(
                                                        st.id,
                                                        c === true,
                                                    )
                                                }
                                            />
                                            <span className="flex-1">
                                                {st.label}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {st.classroom ?? '—'}
                                            </span>
                                        </label>
                                    </li>
                                ))
                            )}
                        </ul>
                        <InputError
                            message={passengerForm.errors.student_ids}
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="tr-point">
                            Titik jemput (opsional)
                        </Label>
                        <Input
                            id="tr-point"
                            value={passengerForm.data.pickup_point}
                            onChange={(e) =>
                                passengerForm.setData(
                                    'pickup_point',
                                    e.target.value,
                                )
                            }
                            placeholder="Depan Masjid Agung"
                        />
                        <InputError
                            message={passengerForm.errors.pickup_point}
                        />
                    </div>
                </div>
            </FormDialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title={
                    deleteTarget
                        ? `Hapus rute ${deleteTarget.name}?`
                        : 'Hapus rute?'
                }
                description="Semua data peserta di rute ini juga akan dihapus."
                confirmLabel="Hapus rute"
                variant="destructive"
                loading={deleting}
                onConfirm={confirmDelete}
            />

            <ConfirmDialog
                open={removingPassenger !== null}
                onOpenChange={(open) => !open && setRemovingPassenger(null)}
                title={`Keluarkan ${removingPassenger?.name ?? 'siswa'} dari rute?`}
                description={`${removingPassenger?.name ?? 'Siswa'} tidak lagi terdaftar sebagai peserta rute ${removingPassenger?.route ?? ''}.`}
                confirmLabel="Keluarkan"
                onConfirm={() => {
                    if (removingPassenger === null) {
                        return;
                    }

                    router.delete(
                        TransportRouteController.removePassenger.url(
                            removingPassenger.id,
                        ),
                        {
                            preserveScroll: true,
                            onFinish: () => setRemovingPassenger(null),
                        },
                    );
                }}
            />
        </StaffLayout>
    );
}

TransportRoutesIndex.layout = (page: ReactNode) => page;
