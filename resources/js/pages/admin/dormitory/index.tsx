import { Head, router, useForm } from '@inertiajs/react';
import { Plus, UserMinus, UserPlus } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import DormitoryController from '@/actions/App/Http/Controllers/Admin/DormitoryController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import { StatusBadge } from '@/components/app/status-badge';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type Occupant = {
    id: number;
    student_id: number;
    nis: string;
    name: string;
    placed_on: string;
    notes: string | null;
};

type RoomRow = {
    id: number;
    unit_id: number;
    unit: string;
    name: string;
    building: string | null;
    gender: 'L' | 'P';
    gender_label: string;
    capacity: number;
    occupied: number;
    is_active: boolean;
    occupants: Occupant[];
};

type StudentOption = {
    id: number;
    nis: string;
    name: string;
    gender: 'L' | 'P';
};

type Props = {
    rooms: PaginatedResource<RoomRow>;
    units: { id: number; code: string; name: string }[];
    availableStudents: StudentOption[];
    today: string;
    filters: {
        unit_id: number | null;
        gender: string;
        search: string;
    };
};

const ALL_VALUE = 'semua';

export default function DormitoryIndex({
    rooms,
    units,
    availableStudents,
    today,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [roomDialogOpen, setRoomDialogOpen] = useState(false);
    const [editingRoom, setEditingRoom] = useState<RoomRow | null>(null);
    const [placingRoom, setPlacingRoom] = useState<RoomRow | null>(null);
    const [endingOccupant, setEndingOccupant] = useState<{
        roomName: string;
        occupant: Occupant;
    } | null>(null);

    const roomForm = useForm({
        unit_id: String(filters.unit_id ?? units[0]?.id ?? ''),
        name: '',
        building: '',
        gender: 'L' as 'L' | 'P',
        capacity: '8',
        is_active: true,
    });

    const placeForm = useForm({
        student_id: '',
        placed_on: today,
        notes: '',
    });

    const endForm = useForm({
        left_on: today,
    });

    const applyFilters = (next: {
        gender?: string;
        search?: string;
        page?: number;
    }): void => {
        router.get(
            DormitoryController.index.url({
                query: {
                    unit_id: filters.unit_id ?? undefined,
                    gender:
                        (next.gender ?? filters.gender) !== ''
                            ? (next.gender ?? filters.gender)
                            : undefined,
                    search:
                        (next.search ?? search).trim() !== ''
                            ? (next.search ?? search).trim()
                            : undefined,
                    page: next.page,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openCreateRoom = (): void => {
        setEditingRoom(null);
        roomForm.reset();
        roomForm.clearErrors();
        roomForm.setData({
            unit_id: String(filters.unit_id ?? units[0]?.id ?? ''),
            name: '',
            building: '',
            gender: 'L',
            capacity: '8',
            is_active: true,
        });
        setRoomDialogOpen(true);
    };

    const openEditRoom = (room: RoomRow): void => {
        setEditingRoom(room);
        roomForm.clearErrors();
        roomForm.setData({
            unit_id: String(room.unit_id),
            name: room.name,
            building: room.building ?? '',
            gender: room.gender,
            capacity: String(room.capacity),
            is_active: room.is_active,
        });
        setRoomDialogOpen(true);
    };

    const submitRoom = (event: FormEvent): void => {
        event.preventDefault();
        const url = editingRoom
            ? DormitoryController.updateRoom.url(editingRoom.id)
            : DormitoryController.storeRoom.url();
        const method = editingRoom ? 'put' : 'post';

        roomForm.submit(method, url, {
            preserveScroll: true,
            onSuccess: () => setRoomDialogOpen(false),
        });
    };

    const openPlaceDialog = (room: RoomRow): void => {
        setPlacingRoom(room);
        placeForm.reset();
        placeForm.clearErrors();
        placeForm.setData({
            student_id: '',
            placed_on: today,
            notes: '',
        });
    };

    const submitPlace = (event: FormEvent): void => {
        event.preventDefault();
        if (!placingRoom) {
            return;
        }

        placeForm.post(DormitoryController.placeStudent.url(placingRoom.id), {
            preserveScroll: true,
            onSuccess: () => setPlacingRoom(null),
        });
    };

    const submitEndPlacement = (event: FormEvent): void => {
        event.preventDefault();
        if (!endingOccupant) {
            return;
        }

        endForm.post(
            DormitoryController.endPlacement.url(endingOccupant.occupant.id),
            {
                preserveScroll: true,
                onSuccess: () => setEndingOccupant(null),
            },
        );
    };

    const eligibleStudents = placingRoom
        ? availableStudents.filter((s) => s.gender === placingRoom.gender)
        : [];

    const columns: DataTableColumn<RoomRow>[] = [
        {
            key: 'name',
            label: 'Kamar',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    {row.building && (
                        <div className="text-xs text-muted-foreground">
                            {row.building}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'unit',
            label: 'Unit',
            className: 'hidden @3xl:table-cell',
            render: (row) => (
                <span className="text-sm text-muted-foreground">
                    {row.unit}
                </span>
            ),
        },
        {
            key: 'gender',
            label: 'Jenis Kelamin',
            render: (row) => (
                <StatusBadge variant="muted">{row.gender_label}</StatusBadge>
            ),
        },
        {
            key: 'capacity',
            label: 'Kapasitas',
            render: (row) => {
                const full = row.occupied >= row.capacity;

                return (
                    <div className="flex items-center gap-2 tabular-nums">
                        <span className="font-medium">
                            {row.occupied} / {row.capacity}
                        </span>
                        <StatusBadge variant={full ? 'warning' : 'success'}>
                            {full ? 'Penuh' : 'Tersedia'}
                        </StatusBadge>
                    </div>
                );
            },
        },
        {
            key: 'occupants',
            label: 'Penghuni',
            className: 'hidden @3xl:table-cell',
            render: (row) =>
                row.occupants.length === 0 ? (
                    <span className="text-xs text-muted-foreground">
                        Belum ada penghuni
                    </span>
                ) : (
                    <ul className="space-y-1">
                        {row.occupants.map((occ) => (
                            <li
                                key={occ.id}
                                className="flex items-center justify-between gap-2 text-xs"
                            >
                                <span className="truncate">
                                    {occ.name}{' '}
                                    <span className="text-muted-foreground">
                                        ({occ.nis} ·{' '}
                                        <DateText value={occ.placed_on} />)
                                    </span>
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="h-6 px-1.5 text-destructive hover:text-destructive"
                                    aria-label={`Keluarkan ${occ.name}`}
                                    onClick={() => {
                                        endForm.setData('left_on', today);
                                        endForm.clearErrors();
                                        setEndingOccupant({
                                            roomName: row.name,
                                            occupant: occ,
                                        });
                                    }}
                                >
                                    <UserMinus className="size-3.5" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (row) => (
                <StatusBadge variant={row.is_active ? 'success' : 'muted'}>
                    {row.is_active ? 'Aktif' : 'Nonaktif'}
                </StatusBadge>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => (
                <RowActions
                    itemName={row.name}
                    onEdit={() => openEditRoom(row)}
                    onDelete={
                        row.occupied === 0
                            ? () =>
                                  router.delete(
                                      DormitoryController.destroyRoom.url(
                                          row.id,
                                      ),
                                      { preserveScroll: true },
                                  )
                            : undefined
                    }
                    deleteTitle="Hapus kamar asrama?"
                >
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                disabled={
                                    !row.is_active ||
                                    row.occupied >= row.capacity
                                }
                                aria-label={`Tempatkan siswa ke ${row.name}`}
                                onClick={() => openPlaceDialog(row)}
                            >
                                <UserPlus className="size-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Tempatkan siswa</TooltipContent>
                    </Tooltip>
                </RowActions>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Kamar Asrama',
                    href: DormitoryController.index.url(),
                },
            ]}
        >
            <Head title="Kamar Asrama" />

            <div className="space-y-6">
                <PageHeader
                    title="Kamar Asrama"
                    description="Kelola kamar asrama, kapasitas, dan penempatan siswa sesuai jenis kelamin."
                    actions={
                        <Button type="button" onClick={openCreateRoom}>
                            <Plus className="size-4" />
                            Tambah kamar
                        </Button>
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <form
                        className="flex flex-1 flex-wrap items-center gap-2 sm:max-w-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search });
                        }}
                    >
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama kamar atau gedung"
                            aria-label="Cari kamar asrama"
                        />
                    </form>

                    <Select
                        value={
                            filters.gender !== '' ? filters.gender : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                gender: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-44"
                            aria-label="Saring jenis kelamin"
                        >
                            <SelectValue placeholder="Jenis kelamin" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua jenis kelamin
                            </SelectItem>
                            <SelectItem value="L">Laki-laki</SelectItem>
                            <SelectItem value="P">Perempuan</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={rooms.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: rooms.meta.current_page,
                        lastPage: rooms.meta.last_page,
                        perPage: rooms.meta.per_page,
                        total: rooms.meta.total,
                        from: rooms.meta.from,
                        to: rooms.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada kamar asrama',
                        description:
                            'Tambahkan kamar asrama untuk mulai menempatkan siswa.',
                        action: (
                            <Button type="button" onClick={openCreateRoom}>
                                <Plus className="size-4" />
                                Tambah kamar
                            </Button>
                        ),
                    }}
                />
            </div>

            <FormDialog
                open={roomDialogOpen}
                onOpenChange={setRoomDialogOpen}
                title={
                    editingRoom ? 'Ubah kamar asrama' : 'Tambah kamar asrama'
                }
                submitLabel={editingRoom ? 'Simpan perubahan' : 'Simpan'}
                processing={roomForm.processing}
                onSubmit={submitRoom}
            >
                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="room-unit">Unit</Label>
                        <Select
                            value={roomForm.data.unit_id}
                            onValueChange={(v) =>
                                roomForm.setData('unit_id', v)
                            }
                        >
                            <SelectTrigger id="room-unit">
                                <SelectValue placeholder="Pilih unit" />
                            </SelectTrigger>
                            <SelectContent>
                                {units.map((u) => (
                                    <SelectItem key={u.id} value={String(u.id)}>
                                        {u.code} — {u.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={roomForm.errors.unit_id} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="room-name">Nama kamar</Label>
                        <Input
                            id="room-name"
                            value={roomForm.data.name}
                            onChange={(e) =>
                                roomForm.setData('name', e.target.value)
                            }
                            placeholder="Contoh: Kamar Abu Bakar 01"
                        />
                        <InputError message={roomForm.errors.name} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="room-building">Gedung (opsional)</Label>
                        <Input
                            id="room-building"
                            value={roomForm.data.building}
                            onChange={(e) =>
                                roomForm.setData('building', e.target.value)
                            }
                            placeholder="Contoh: Gedung Putra A"
                        />
                        <InputError message={roomForm.errors.building} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="room-gender">Jenis kelamin</Label>
                            <Select
                                value={roomForm.data.gender}
                                onValueChange={(v) =>
                                    roomForm.setData('gender', v as 'L' | 'P')
                                }
                            >
                                <SelectTrigger id="room-gender">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="L">Laki-laki</SelectItem>
                                    <SelectItem value="P">Perempuan</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={roomForm.errors.gender} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="room-capacity">Kapasitas</Label>
                            <Input
                                id="room-capacity"
                                type="number"
                                min={1}
                                max={100}
                                value={roomForm.data.capacity}
                                onChange={(e) =>
                                    roomForm.setData('capacity', e.target.value)
                                }
                            />
                            <InputError message={roomForm.errors.capacity} />
                        </div>
                    </div>

                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={roomForm.data.is_active}
                            onCheckedChange={(checked) =>
                                roomForm.setData('is_active', checked === true)
                            }
                        />
                        <span>Kamar aktif</span>
                    </label>
                </div>
            </FormDialog>

            <FormDialog
                open={placingRoom !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPlacingRoom(null);
                    }
                }}
                title={
                    placingRoom
                        ? `Tempatkan siswa ke ${placingRoom.name}`
                        : 'Tempatkan siswa'
                }
                submitLabel="Tempatkan"
                processing={placeForm.processing}
                onSubmit={submitPlace}
            >
                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="place-student">
                            Siswa ({placingRoom?.gender_label})
                        </Label>
                        <Select
                            value={placeForm.data.student_id}
                            onValueChange={(v) =>
                                placeForm.setData('student_id', v)
                            }
                        >
                            <SelectTrigger id="place-student">
                                <SelectValue placeholder="Pilih siswa aktif" />
                            </SelectTrigger>
                            <SelectContent>
                                {eligibleStudents.map((s) => (
                                    <SelectItem key={s.id} value={String(s.id)}>
                                        {s.name} ({s.nis})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={placeForm.errors.student_id} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="place-date">Tanggal masuk</Label>
                        <DateInput
                            id="place-date"
                            value={placeForm.data.placed_on}
                            onChange={(e) =>
                                placeForm.setData('placed_on', e.target.value)
                            }
                        />
                        <InputError message={placeForm.errors.placed_on} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="place-notes">Catatan (opsional)</Label>
                        <Input
                            id="place-notes"
                            value={placeForm.data.notes}
                            onChange={(e) =>
                                placeForm.setData('notes', e.target.value)
                            }
                        />
                        <InputError message={placeForm.errors.notes} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={endingOccupant !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEndingOccupant(null);
                    }
                }}
                title={
                    endingOccupant
                        ? `Keluarkan ${endingOccupant.occupant.name}`
                        : 'Keluarkan penghuni'
                }
                description={
                    endingOccupant
                        ? `Siswa akan dikeluarkan dari kamar ${endingOccupant.roomName}.`
                        : undefined
                }
                submitLabel="Keluarkan"
                processing={endForm.processing}
                onSubmit={submitEndPlacement}
            >
                <div className="space-y-2">
                    <Label htmlFor="end-date">Tanggal keluar</Label>
                    <DateInput
                        id="end-date"
                        value={endForm.data.left_on}
                        onChange={(e) =>
                            endForm.setData('left_on', e.target.value)
                        }
                    />
                    <InputError message={endForm.errors.left_on} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

DormitoryIndex.layout = (page: ReactNode) => page;
