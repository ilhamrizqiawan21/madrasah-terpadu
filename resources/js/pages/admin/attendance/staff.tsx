import { Head, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Info, Pencil, RotateCcw, Search } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import StaffAttendanceController from '@/actions/App/Http/Controllers/Admin/StaffAttendanceController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import {
    StatusBadge,
    type StatusBadgeVariant,
} from '@/components/app/status-badge';
import { TimeInput } from '@/components/app/time-input';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { formatClock } from '@/lib/format';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type AttendanceItem = {
    id: number;
    status: 'present' | 'late' | 'leave' | 'sick' | 'absent';
    source: 'manual' | 'gate';
    source_label: string;
    is_verified: boolean;
    verified_at: string | null;
    verified_by_name: string | null;
    check_in_time: string | null;
    check_out_time: string | null;
    note: string | null;
};

type StaffRow = {
    user_id: number;
    name: string;
    username: string;
    attendance: AttendanceItem | null;
};

type Props = {
    rows: PaginatedResource<StaffRow>;
    unverifiedCount: number;
    filters: {
        work_date: string;
        search: string;
        unverified: boolean;
    };
};

const statusLabel: Record<string, string> = {
    present: 'Hadir',
    late: 'Terlambat',
    leave: 'Izin',
    sick: 'Sakit',
    absent: 'Alpa',
};

const statusVariant: Record<string, StatusBadgeVariant> = {
    present: 'success',
    late: 'warning',
    leave: 'default',
    sick: 'muted',
    absent: 'destructive',
};

export default function StaffAttendanceIndex({
    rows,
    unverifiedCount,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [verifyingId, setVerifyingId] = useState<number | null>(null);
    const [bulkVerifyOpen, setBulkVerifyOpen] = useState(false);
    const [bulkConfirmCount, setBulkConfirmCount] = useState(0);
    const [bulkVerifying, setBulkVerifying] = useState(false);
    const [editing, setEditing] = useState<StaffRow | null>(null);

    const form = useForm({
        user_id: 0,
        work_date: filters.work_date,
        status: 'present',
        check_in_time: '',
        check_out_time: '',
        note: '',
    });

    const applyFilter = (next: {
        work_date?: string;
        search?: string;
        unverified?: boolean;
        page?: number;
    }): void => {
        const nextDate = next.work_date ?? filters.work_date;
        const nextSearch = (next.search ?? search).trim();
        const nextUnverified =
            next.unverified !== undefined
                ? next.unverified
                : filters.unverified;

        setSelectedIds([]);

        router.get(
            StaffAttendanceController.index.url({
                query: {
                    work_date: nextDate,
                    search: nextSearch || undefined,
                    unverified: nextUnverified ? '1' : undefined,
                    page: next.page ?? undefined,
                },
            }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    const resetFilters = (): void => {
        setSearch('');
        applyFilter({ search: '', unverified: false, page: 1 });
    };

    const openEdit = (row: StaffRow): void => {
        setEditing(row);
        form.clearErrors();
        form.setData({
            user_id: row.user_id,
            work_date: filters.work_date,
            status: row.attendance?.status ?? 'present',
            check_in_time: row.attendance?.check_in_time ?? '',
            check_out_time: row.attendance?.check_out_time ?? '',
            note: row.attendance?.note ?? '',
        });
    };

    const handleSave = (e: FormEvent<HTMLFormElement>): void => {
        e.preventDefault();
        if (!editing) {
            return;
        }

        form.transform((data) => ({
            ...data,
            check_in_time: data.check_in_time || null,
            check_out_time: data.check_out_time || null,
            note: data.note || null,
        }));

        form.post(StaffAttendanceController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                if (editing.attendance) {
                    setSelectedIds((prev) =>
                        prev.filter((id) => id !== editing.attendance?.id),
                    );
                }
                setEditing(null);
            },
        });
    };

    const verifySingle = (attendanceId: number): void => {
        setVerifyingId(attendanceId);
        router.post(
            StaffAttendanceController.verify.url(),
            { ids: [attendanceId] },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedIds((prev) =>
                        prev.filter((id) => id !== attendanceId),
                    );
                },
                onFinish: () => setVerifyingId(null),
            },
        );
    };

    const submitBulkVerify = (): void => {
        if (selectedIds.length === 0) {
            return;
        }

        setBulkVerifying(true);
        router.post(
            StaffAttendanceController.verify.url(),
            { ids: selectedIds },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedIds([]);
                    setBulkVerifyOpen(false);
                },
                onFinish: () => setBulkVerifying(false),
            },
        );
    };

    const selectableIds = rows.data
        .filter((row) => row.attendance !== null && !row.attendance.is_verified)
        .map((row) => row.attendance!.id);

    const allVisibleSelected =
        selectableIds.length > 0 &&
        selectableIds.every((id) => selectedIds.includes(id));
    const someVisibleSelected =
        !allVisibleSelected &&
        selectableIds.some((id) => selectedIds.includes(id));

    const toggleAllVisible = (): void => {
        if (allVisibleSelected) {
            setSelectedIds((prev) =>
                prev.filter((id) => !selectableIds.includes(id)),
            );
            return;
        }

        setSelectedIds((prev) =>
            Array.from(new Set([...prev, ...selectableIds])),
        );
    };

    const toggleRow = (attendanceId: number): void => {
        setSelectedIds((prev) =>
            prev.includes(attendanceId)
                ? prev.filter((item) => item !== attendanceId)
                : [...prev, attendanceId],
        );
    };

    const hasActiveFilters = filters.search !== '' || filters.unverified;

    const columns: DataTableColumn<StaffRow>[] = [
        {
            key: 'select',
            label: '',
            className: 'w-10',
            render: (row) =>
                row.attendance && !row.attendance.is_verified ? (
                    <Checkbox
                        checked={selectedIds.includes(row.attendance.id)}
                        onCheckedChange={() => toggleRow(row.attendance!.id)}
                        aria-label={`Pilih ${row.name}`}
                    />
                ) : (
                    <span aria-hidden="true" className="block size-4" />
                ),
        },
        {
            key: 'name',
            label: 'Pegawai',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        @{row.username}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (row) =>
                row.attendance ? (
                    <StatusBadge
                        variant={
                            statusVariant[row.attendance.status] ?? 'muted'
                        }
                    >
                        {statusLabel[row.attendance.status] ??
                            row.attendance.status}
                    </StatusBadge>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        Belum tercatat
                    </span>
                ),
        },
        {
            key: 'check_in',
            label: 'Masuk',
            className: 'tabular-nums',
            render: (row) => formatClock(row.attendance?.check_in_time),
        },
        {
            key: 'check_out',
            label: 'Pulang',
            className: 'tabular-nums',
            render: (row) => formatClock(row.attendance?.check_out_time),
        },
        {
            key: 'source',
            label: 'Sumber',
            render: (row) => {
                if (!row.attendance) {
                    return (
                        <span className="text-xs text-muted-foreground">—</span>
                    );
                }

                if (row.attendance.source === 'gate') {
                    return (
                        <div className="inline-flex flex-wrap items-center justify-center gap-1.5">
                            <StatusBadge variant="default">Gerbang</StatusBadge>
                            {row.attendance.is_verified ? (
                                <StatusBadge variant="success">
                                    Sudah dicek
                                </StatusBadge>
                            ) : (
                                <StatusBadge variant="attention">
                                    Belum dicek
                                </StatusBadge>
                            )}
                        </div>
                    );
                }

                return <StatusBadge variant="muted">Manual</StatusBadge>;
            },
        },
        {
            key: 'note',
            label: 'Catatan',
            render: (row) => (
                <span className="text-xs text-muted-foreground">
                    {row.attendance?.note ?? '—'}
                </span>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            render: (row) => (
                <div className="inline-flex items-center justify-center gap-1">
                    {row.attendance && !row.attendance.is_verified ? (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="text-primary hover:bg-primary/10 hover:text-primary"
                                    disabled={verifyingId === row.attendance.id}
                                    onClick={() =>
                                        verifySingle(row.attendance!.id)
                                    }
                                    aria-label={`Tandai sudah dicek ${row.name}`}
                                >
                                    <CheckCircle2
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Tandai sudah dicek</TooltipContent>
                        </Tooltip>
                    ) : (
                        <span aria-hidden="true" className="size-9" />
                    )}

                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                onClick={() => openEdit(row)}
                                aria-label={
                                    row.attendance
                                        ? `Koreksi presensi ${row.name}`
                                        : `Catat presensi ${row.name}`
                                }
                            >
                                <Pencil className="size-4" strokeWidth={1.75} />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            {row.attendance
                                ? 'Koreksi / ubah presensi'
                                : 'Catat presensi'}
                        </TooltipContent>
                    </Tooltip>
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Absensi Pegawai',
                    href: StaffAttendanceController.index.url(),
                },
            ]}
        >
            <Head title="Absensi Pegawai" />

            <div className="space-y-4">
                <PageHeader
                    title="Absensi Pegawai"
                    description="Rekap kehadiran harian guru dan staf madrasah."
                    actions={
                        <>
                            {selectedIds.length > 0 && (
                                <>
                                    <Button
                                        type="button"
                                        onClick={() => {
                                            setBulkConfirmCount(
                                                selectedIds.length,
                                            );
                                            setBulkVerifyOpen(true);
                                        }}
                                    >
                                        <CheckCircle2
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Tandai sudah dicek ({selectedIds.length}
                                        )
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setSelectedIds([])}
                                    >
                                        Batal pilih
                                    </Button>
                                </>
                            )}
                            <ExportButtons current />
                        </>
                    }
                />

                <div className="flex items-start gap-2.5 rounded-lg border border-border bg-card px-3.5 py-2.5 text-sm text-muted-foreground">
                    <Info
                        className="mt-0.5 size-4 shrink-0 text-primary"
                        strokeWidth={1.75}
                    />
                    <span>
                        Baris presensi dari gerbang baru memengaruhi potongan
                        gaji setelah ditandai sudah dicek atau dikoreksi.
                    </span>
                </div>

                <div className="flex flex-wrap items-end gap-3 rounded-lg border bg-card p-3">
                    <div className="w-full space-y-1 sm:w-44">
                        <Label className="text-xs">Tanggal</Label>
                        <DateInput
                            value={filters.work_date}
                            onChange={(e) =>
                                applyFilter({
                                    work_date: e.target.value,
                                    page: 1,
                                })
                            }
                        />
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter({ search, page: 1 });
                        }}
                        className="flex w-full min-w-[200px] flex-1 items-center gap-2 sm:w-auto sm:max-w-sm"
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari nama atau username pegawai..."
                                aria-label="Cari nama atau username pegawai"
                                className="pl-8"
                            />
                        </div>
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>

                    <label className="flex h-9 cursor-pointer items-center gap-2 rounded-md border border-input bg-card px-3 text-sm select-none">
                        <Checkbox
                            checked={filters.unverified}
                            onCheckedChange={(checked) =>
                                applyFilter({
                                    unverified: checked === true,
                                    page: 1,
                                })
                            }
                        />
                        <span>Belum dicek</span>
                        {unverifiedCount > 0 && (
                            <StatusBadge variant="attention">
                                {unverifiedCount}
                            </StatusBadge>
                        )}
                    </label>

                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={resetFilters}
                        >
                            <RotateCcw
                                className="size-3.5"
                                strokeWidth={1.75}
                            />
                            Reset
                        </Button>
                    )}

                    {selectableIds.length > 0 && (
                        <div className="flex items-center gap-2 lg:ml-auto">
                            <Checkbox
                                id="select-all-unverified"
                                checked={
                                    allVisibleSelected
                                        ? true
                                        : someVisibleSelected
                                          ? 'indeterminate'
                                          : false
                                }
                                onCheckedChange={toggleAllVisible}
                            />
                            <Label
                                htmlFor="select-all-unverified"
                                className="cursor-pointer text-sm font-normal text-muted-foreground"
                            >
                                Pilih semua belum dicek ({selectableIds.length})
                            </Label>
                        </div>
                    )}
                </div>

                <DataTable
                    columns={columns}
                    data={rows.data}
                    rowKey={(row) => row.user_id}
                    loading={loading}
                    pagination={{
                        currentPage: rows.meta.current_page,
                        lastPage: rows.meta.last_page,
                        perPage: rows.meta.per_page,
                        total: rows.meta.total,
                        from: rows.meta.from,
                        to: rows.meta.to,
                    }}
                    onPageChange={(page) => applyFilter({ page })}
                    empty={
                        filters.unverified
                            ? {
                                  title: 'Tidak ada baris belum dicek',
                                  description:
                                      'Semua catatan presensi pada tanggal ini sudah dicek atau belum ada scan gerbang.',
                                  action: (
                                      <Button
                                          type="button"
                                          variant="outline"
                                          onClick={resetFilters}
                                      >
                                          Tampilkan semua pegawai
                                      </Button>
                                  ),
                              }
                            : {
                                  title: 'Tidak ada data pegawai',
                                  description:
                                      'Belum ada akun pegawai yang cocok dengan pencarian.',
                                  action: hasActiveFilters ? (
                                      <Button
                                          type="button"
                                          variant="outline"
                                          onClick={resetFilters}
                                      >
                                          Reset saringan
                                      </Button>
                                  ) : undefined,
                              }
                    }
                />
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEditing(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editing?.attendance
                                ? 'Koreksi Presensi Pegawai'
                                : 'Catat Presensi Pegawai'}
                        </DialogTitle>
                        <DialogDescription>
                            {editing?.name} · {filters.work_date}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        noValidate
                        onSubmit={handleSave}
                        className="space-y-4"
                    >
                        {editing?.attendance &&
                            !editing.attendance.is_verified && (
                                <div className="flex items-start gap-2 rounded-md border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                                    <Info
                                        className="mt-0.5 size-3.5 shrink-0 text-primary"
                                        strokeWidth={1.75}
                                    />
                                    <span>
                                        Menyimpan perubahan pada baris gerbang
                                        ini sekaligus menandainya sudah dicek.
                                    </span>
                                </div>
                            )}

                        <div className="space-y-1.5">
                            <Label>Status Kehadiran</Label>
                            <Select
                                value={form.data.status}
                                onValueChange={(value) =>
                                    form.setData('status', value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="present">
                                        Hadir
                                    </SelectItem>
                                    <SelectItem value="late">
                                        Terlambat
                                    </SelectItem>
                                    <SelectItem value="leave">Izin</SelectItem>
                                    <SelectItem value="sick">Sakit</SelectItem>
                                    <SelectItem value="absent">Alpa</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.status} />
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label>Jam Masuk</Label>
                                <TimeInput
                                    value={form.data.check_in_time}
                                    onChange={(value) =>
                                        form.setData('check_in_time', value)
                                    }
                                />
                                <InputError
                                    message={form.errors.check_in_time}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label>Jam Pulang</Label>
                                <TimeInput
                                    placeholder="14.00"
                                    value={form.data.check_out_time}
                                    onChange={(value) =>
                                        form.setData('check_out_time', value)
                                    }
                                />
                                <InputError
                                    message={form.errors.check_out_time}
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Catatan</Label>
                            <Input
                                value={form.data.note}
                                onChange={(e) =>
                                    form.setData('note', e.target.value)
                                }
                                placeholder="Opsional..."
                            />
                            <InputError message={form.errors.note} />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditing(null)}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={bulkVerifyOpen}
                onOpenChange={(open) => {
                    if (!open && !bulkVerifying) {
                        setBulkVerifyOpen(false);
                    }
                }}
                variant="default"
                title="Tandai presensi sudah dicek?"
                description={`Anda akan menandai ${bulkConfirmCount} catatan presensi gerbang sebagai sudah dicek. Setelah ditandai, catatan tersebut ikut diperhitungkan dalam potongan gaji bulanan.`}
                confirmLabel="Tandai sudah dicek"
                loading={bulkVerifying}
                onConfirm={submitBulkVerify}
            />
        </StaffLayout>
    );
}

StaffAttendanceIndex.layout = (page: ReactNode) => page;
