import { Head, router, useForm } from '@inertiajs/react';
import { Check, Plus, X } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import BiometricLogController from '@/actions/App/Http/Controllers/Admin/BiometricLogController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import { StatusBadge } from '@/components/app/status-badge';
import { TimeInput } from '@/components/app/time-input';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';
import { formatClock } from '@/lib/format';

type BiometricRow = {
    id: number;
    unit_id: number;
    unit: string;
    device_name: string;
    device_pin: string;
    person_name: string;
    person_type: string;
    person_type_label: string;
    scanned_date: string;
    scanned_time: string;
    direction: string;
    direction_label: string;
    verify_mode: string;
    verify_mode_label: string;
    sync_status: string;
    sync_status_label: string;
};

type Props = {
    logs: PaginatedResource<BiometricRow>;
    units: { id: number; code: string; name: string }[];
    defaults: {
        scanned_date: string;
        scanned_time: string;
    };
    filters: {
        unit_id: number | null;
        date: string;
        direction: string;
        search: string;
    };
};

const ALL_VALUE = 'semua';

export default function BiometricLogsIndex({
    logs,
    units,
    defaults,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [dialogOpen, setDialogOpen] = useState(false);

    const form = useForm({
        unit_id: String(filters.unit_id ?? units[0]?.id ?? ''),
        device_name: 'Mesin Gerbang Utama',
        device_pin: '',
        person_name: '',
        person_type: 'staff',
        scanned_date: defaults.scanned_date,
        scanned_time: defaults.scanned_time,
        direction: 'in',
        verify_mode: 'fingerprint',
    });

    const applyFilters = (next: {
        date?: string;
        direction?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextDate = next.date ?? filters.date;
        const nextDirection = next.direction ?? filters.direction;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            BiometricLogController.index.url({
                query: {
                    unit_id: filters.unit_id ?? undefined,
                    date: nextDate !== '' ? nextDate : undefined,
                    direction: nextDirection !== '' ? nextDirection : undefined,
                    search: nextSearch !== '' ? nextSearch : undefined,
                    page: next.page,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post(BiometricLogController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setDialogOpen(false);
                form.reset('device_pin', 'person_name');
            },
        });
    };

    const columns: DataTableColumn<BiometricRow>[] = [
        {
            key: 'scanned',
            label: 'Waktu Scan',
            render: (row) => (
                <div className="tabular-nums">
                    <div className="font-medium text-foreground">
                        <DateText value={row.scanned_date} />
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {formatClock(row.scanned_time)} WITA
                    </div>
                </div>
            ),
        },
        {
            key: 'person',
            label: 'Nama & PIN',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.person_name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.person_type_label} · PIN {row.device_pin}
                    </div>
                </div>
            ),
        },
        {
            key: 'device',
            label: 'Mesin',
            className: 'hidden @3xl:table-cell',
            render: (row) => (
                <div>
                    <div className="text-sm text-foreground">
                        {row.device_name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.unit} · {row.verify_mode_label}
                    </div>
                </div>
            ),
        },
        {
            key: 'direction',
            label: 'Arah',
            render: (row) => (
                <StatusBadge
                    variant={row.direction === 'in' ? 'default' : 'muted'}
                >
                    {row.direction_label}
                </StatusBadge>
            ),
        },
        {
            key: 'sync_status',
            label: 'Status',
            render: (row) => (
                <StatusBadge
                    variant={
                        row.sync_status === 'matched'
                            ? 'success'
                            : row.sync_status === 'ignored'
                              ? 'warning'
                              : 'muted'
                    }
                >
                    {row.sync_status_label}
                </StatusBadge>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => (
                <RowActions
                    itemName={row.person_name}
                    onDelete={() =>
                        router.delete(
                            BiometricLogController.destroy.url(row.id),
                            { preserveScroll: true },
                        )
                    }
                    deleteTitle="Hapus log biometrik?"
                >
                    {row.sync_status !== 'matched' && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Tandai cocok ${row.person_name}`}
                                    onClick={() =>
                                        router.patch(
                                            BiometricLogController.updateStatus.url(
                                                row.id,
                                            ),
                                            { sync_status: 'matched' },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Check className="size-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Tandai cocok</TooltipContent>
                        </Tooltip>
                    )}
                    {row.sync_status !== 'ignored' && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Abaikan ${row.person_name}`}
                                    onClick={() =>
                                        router.patch(
                                            BiometricLogController.updateStatus.url(
                                                row.id,
                                            ),
                                            { sync_status: 'ignored' },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <X className="size-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Abaikan</TooltipContent>
                        </Tooltip>
                    )}
                </RowActions>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Mesin Sidik Jari',
                    href: BiometricLogController.index.url(),
                },
            ]}
        >
            <Head title="Mesin Sidik Jari" />

            <div className="space-y-6">
                <PageHeader
                    title="Mesin Sidik Jari"
                    description="Pantau dan catat log scan dari mesin absensi biometrik (sidik jari, wajah, kartu)."
                    actions={
                        <Button
                            type="button"
                            onClick={() => setDialogOpen(true)}
                        >
                            <Plus className="size-4" />
                            Catat log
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
                            placeholder="Cari nama, PIN, atau nama mesin"
                            aria-label="Cari log biometrik"
                        />
                    </form>

                    <div className="w-44">
                        <DateInput
                            aria-label="Saring tanggal scan"
                            value={filters.date}
                            onChange={(e) =>
                                applyFilters({ date: e.target.value })
                            }
                        />
                    </div>

                    <Select
                        value={
                            filters.direction !== ''
                                ? filters.direction
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                direction: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-36"
                            aria-label="Saring arah scan"
                        >
                            <SelectValue placeholder="Arah" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua arah
                            </SelectItem>
                            <SelectItem value="in">Masuk</SelectItem>
                            <SelectItem value="out">Pulang</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={logs.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: logs.meta.current_page,
                        lastPage: logs.meta.last_page,
                        perPage: logs.meta.per_page,
                        total: logs.meta.total,
                        from: logs.meta.from,
                        to: logs.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada log biometrik',
                        description:
                            'Log scan dari mesin absensi biometrik akan tampil di sini.',
                        action: (
                            <Button
                                type="button"
                                onClick={() => setDialogOpen(true)}
                            >
                                <Plus className="size-4" />
                                Catat log
                            </Button>
                        ),
                    }}
                />
            </div>

            <FormDialog
                open={dialogOpen}
                onOpenChange={setDialogOpen}
                title="Catat log mesin biometrik"
                submitLabel="Simpan"
                processing={form.processing}
                onSubmit={submit}
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="bio-unit">Unit</Label>
                            <Select
                                value={form.data.unit_id}
                                onValueChange={(v) =>
                                    form.setData('unit_id', v)
                                }
                            >
                                <SelectTrigger id="bio-unit">
                                    <SelectValue placeholder="Pilih unit" />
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
                            <InputError message={form.errors.unit_id} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="bio-device">Nama mesin</Label>
                            <Input
                                id="bio-device"
                                value={form.data.device_name}
                                onChange={(e) =>
                                    form.setData('device_name', e.target.value)
                                }
                            />
                            <InputError message={form.errors.device_name} />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="bio-pin">PIN di mesin</Label>
                            <Input
                                id="bio-pin"
                                value={form.data.device_pin}
                                onChange={(e) =>
                                    form.setData('device_pin', e.target.value)
                                }
                            />
                            <InputError message={form.errors.device_pin} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="bio-type">Jenis pengguna</Label>
                            <Select
                                value={form.data.person_type}
                                onValueChange={(v) =>
                                    form.setData('person_type', v)
                                }
                            >
                                <SelectTrigger id="bio-type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="staff">
                                        Pegawai
                                    </SelectItem>
                                    <SelectItem value="student">
                                        Siswa
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.person_type} />
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="bio-person">Nama pegawai / siswa</Label>
                        <Input
                            id="bio-person"
                            value={form.data.person_name}
                            onChange={(e) =>
                                form.setData('person_name', e.target.value)
                            }
                        />
                        <InputError message={form.errors.person_name} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="bio-date">Tanggal scan</Label>
                            <DateInput
                                id="bio-date"
                                value={form.data.scanned_date}
                                onChange={(e) =>
                                    form.setData('scanned_date', e.target.value)
                                }
                            />
                            <InputError message={form.errors.scanned_date} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="bio-time">Jam scan</Label>
                            <TimeInput
                                id="bio-time"
                                value={form.data.scanned_time}
                                onChange={(v) =>
                                    form.setData('scanned_time', v)
                                }
                            />
                            <InputError message={form.errors.scanned_time} />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="bio-dir">Arah</Label>
                            <Select
                                value={form.data.direction}
                                onValueChange={(v) =>
                                    form.setData('direction', v)
                                }
                            >
                                <SelectTrigger id="bio-dir">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="in">Masuk</SelectItem>
                                    <SelectItem value="out">Pulang</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.direction} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="bio-mode">Metode</Label>
                            <Select
                                value={form.data.verify_mode}
                                onValueChange={(v) =>
                                    form.setData('verify_mode', v)
                                }
                            >
                                <SelectTrigger id="bio-mode">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="fingerprint">
                                        Sidik Jari
                                    </SelectItem>
                                    <SelectItem value="face">Wajah</SelectItem>
                                    <SelectItem value="card">Kartu</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.verify_mode} />
                        </div>
                    </div>
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

BiometricLogsIndex.layout = (page: ReactNode) => page;
