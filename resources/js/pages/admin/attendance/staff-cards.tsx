import { Head, router, useForm } from '@inertiajs/react';
import { CreditCard, Printer, ShieldOff } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import StaffCardController from '@/actions/App/Http/Controllers/Admin/StaffCardController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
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

type StaffCardRow = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    unit_id: number | null;
    unit: string | null;
    unit_name: string | null;
    is_active: boolean;
    photo_url: string | null;
    rfid_issued_at: string | null;
};

type Props = {
    staff: PaginatedResource<StaffCardRow>;
    units: { id: number; code: string; name: string }[];
    unitLocked: boolean;
    filters: {
        unit_id: number | null;
        card_status: string;
        search: string;
    };
    csrfToken: string;
};

const ALL_VALUE = 'semua';

function staffInitials(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

export default function StaffCardsIndex({
    staff,
    units,
    unitLocked,
    filters,
    csrfToken,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [registerTarget, setRegisterTarget] = useState<StaffCardRow | null>(
        null,
    );
    const [revokeTarget, setRevokeTarget] = useState<StaffCardRow | null>(null);
    const [revoking, setRevoking] = useState(false);

    const form = useForm({ uid: '' });

    const hasActiveFilters =
        (!unitLocked && filters.unit_id !== null) ||
        filters.card_status !== '' ||
        filters.search !== '';

    const applyFilters = (next: {
        unit_id?: number | null;
        card_status?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextStatus =
            next.card_status !== undefined
                ? next.card_status
                : filters.card_status;
        const nextSearch = (next.search ?? search).trim();

        setSelectedIds([]);

        router.get(
            StaffCardController.index.url(),
            {
                unit_id: nextUnit ?? undefined,
                card_status: nextStatus || undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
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
        applyFilters({
            unit_id: unitLocked ? filters.unit_id : null,
            card_status: '',
            search: '',
            page: 1,
        });
    };

    const openRegister = (row: StaffCardRow): void => {
        setRegisterTarget(row);
        form.clearErrors();
        form.setData('uid', '');
    };

    const submitRegister = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!registerTarget) {
            return;
        }

        form.post(StaffCardController.registerRfid.url(registerTarget.id), {
            preserveScroll: true,
            onSuccess: () => setRegisterTarget(null),
        });
    };

    const confirmRevoke = (): void => {
        if (!revokeTarget) {
            return;
        }

        router.delete(StaffCardController.revoke.url(revokeTarget.id), {
            preserveScroll: true,
            onStart: () => setRevoking(true),
            onFinish: () => {
                setRevoking(false);
                setRevokeTarget(null);
            },
        });
    };

    const pageRowIds = staff.data.map((row) => row.id);
    const allOnPageSelected =
        pageRowIds.length > 0 &&
        pageRowIds.every((id) => selectedIds.includes(id));
    const someOnPageSelected =
        !allOnPageSelected && pageRowIds.some((id) => selectedIds.includes(id));

    const toggleAllOnPage = (): void => {
        if (allOnPageSelected) {
            setSelectedIds((prev) =>
                prev.filter((id) => !pageRowIds.includes(id)),
            );
            return;
        }

        setSelectedIds((prev) => Array.from(new Set([...prev, ...pageRowIds])));
    };

    const toggleRow = (id: number): void => {
        setSelectedIds((prev) =>
            prev.includes(id)
                ? prev.filter((item) => item !== id)
                : [...prev, id],
        );
    };

    const columns: DataTableColumn<StaffCardRow>[] = [
        {
            key: 'select',
            label: '',
            className: 'w-10',
            render: (row) => (
                <Checkbox
                    checked={selectedIds.includes(row.id)}
                    onCheckedChange={() => toggleRow(row.id)}
                    aria-label={`Pilih ${row.name}`}
                />
            ),
        },
        {
            key: 'name',
            label: 'Nama',
            render: (row) => (
                <div className="flex items-center gap-3">
                    {row.photo_url ? (
                        <img
                            src={row.photo_url}
                            alt=""
                            className="size-9 shrink-0 rounded-full object-cover"
                        />
                    ) : (
                        <span
                            aria-hidden
                            className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground"
                        >
                            {staffInitials(row.name)}
                        </span>
                    )}
                    <div className="min-w-0">
                        <div className="font-medium text-foreground">
                            {row.name}
                        </div>
                        {!row.is_active && (
                            <StatusBadge variant="muted">Nonaktif</StatusBadge>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'nip',
            label: 'NIP',
            render: (row) => (
                <span className="text-sm text-foreground tabular-nums">
                    {row.nip ?? '—'}
                </span>
            ),
        },
        {
            key: 'position',
            label: 'Jabatan',
            align: 'left',
            render: (row) => (
                <span className="text-sm text-foreground">
                    {row.position ?? '—'}
                </span>
            ),
        },
        {
            key: 'unit',
            label: 'Unit',
            render: (row) => (
                <span className="text-sm font-medium text-foreground">
                    {row.unit ?? 'Yayasan'}
                </span>
            ),
        },
        {
            key: 'card',
            label: 'Kartu RFID',
            align: 'center',
            render: (row) =>
                row.rfid_issued_at ? (
                    <StatusBadge variant="success">
                        RFID ({row.rfid_issued_at})
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="muted">Belum ada</StatusBadge>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (row) => (
                <div className="inline-flex items-center justify-center gap-1">
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                aria-label={
                                    row.rfid_issued_at
                                        ? `Ganti RFID ${row.name}`
                                        : `Daftar RFID ${row.name}`
                                }
                                onClick={() => openRegister(row)}
                            >
                                <CreditCard
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            {row.rfid_issued_at ? 'Ganti RFID' : 'Daftar RFID'}
                        </TooltipContent>
                    </Tooltip>

                    <form
                        method="POST"
                        action={StaffCardController.printSingle.url(row.id)}
                        target="_blank"
                    >
                        <input type="hidden" name="_token" value={csrfToken} />
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="submit"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Cetak kartu ${row.name}`}
                                >
                                    <Printer
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Cetak kartu</TooltipContent>
                        </Tooltip>
                    </form>

                    {row.rfid_issued_at ? (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Cabut RFID ${row.name}`}
                                    className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    onClick={() => setRevokeTarget(row)}
                                >
                                    <ShieldOff
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Cabut RFID</TooltipContent>
                        </Tooltip>
                    ) : (
                        <span aria-hidden="true" className="size-9" />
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
                    title: 'Kartu Pegawai',
                    href: StaffCardController.index.url(),
                },
            ]}
        >
            <Head title="Kartu Pegawai" />

            <div className="space-y-6">
                <PageHeader
                    title="Kartu Pegawai"
                    description="Daftarkan atau ganti kartu RFID pegawai dan cetak kartu identitas pegawai (PDF)."
                    actions={
                        <>
                            {selectedIds.length > 0 && (
                                <>
                                    <form
                                        method="POST"
                                        action={StaffCardController.printBulk.url()}
                                        target="_blank"
                                    >
                                        <input
                                            type="hidden"
                                            name="_token"
                                            value={csrfToken}
                                        />
                                        {selectedIds.map((id) => (
                                            <input
                                                key={id}
                                                type="hidden"
                                                name="user_ids[]"
                                                value={String(id)}
                                            />
                                        ))}
                                        <Button type="submit" variant="default">
                                            <Printer
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Cetak Terpilih ({selectedIds.length}
                                            )
                                        </Button>
                                    </form>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setSelectedIds([])}
                                    >
                                        Batal pilih
                                    </Button>
                                </>
                            )}
                            <form
                                method="POST"
                                action={StaffCardController.printBulk.url()}
                                target="_blank"
                            >
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={csrfToken}
                                />
                                {filters.unit_id !== null && (
                                    <input
                                        type="hidden"
                                        name="unit_id"
                                        value={String(filters.unit_id)}
                                    />
                                )}
                                {filters.card_status !== '' && (
                                    <input
                                        type="hidden"
                                        name="card_status"
                                        value={filters.card_status}
                                    />
                                )}
                                {filters.search !== '' && (
                                    <input
                                        type="hidden"
                                        name="search"
                                        value={filters.search}
                                    />
                                )}
                                <Button
                                    type="submit"
                                    variant={
                                        selectedIds.length > 0
                                            ? 'outline'
                                            : 'soft'
                                    }
                                    disabled={staff.meta.total === 0}
                                >
                                    <Printer
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Cetak Hasil Filter (PDF)
                                </Button>
                            </form>
                        </>
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    {!unitLocked ? (
                        <Select
                            value={
                                filters.unit_id
                                    ? String(filters.unit_id)
                                    : ALL_VALUE
                            }
                            onValueChange={(value) =>
                                applyFilters({
                                    unit_id:
                                        value === ALL_VALUE
                                            ? null
                                            : Number(value),
                                    page: 1,
                                })
                            }
                        >
                            <SelectTrigger
                                className="w-full sm:w-44"
                                aria-label="Filter unit"
                            >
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
                    ) : (
                        units.length === 1 && (
                            <Select value={String(units[0].id)} disabled>
                                <SelectTrigger
                                    className="w-full sm:w-44"
                                    aria-label="Unit aktif"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={String(units[0].id)}>
                                        {units[0].code} — {units[0].name}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        )
                    )}

                    <Select
                        value={filters.card_status || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                card_status: value === ALL_VALUE ? '' : value,
                                page: 1,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-48"
                            aria-label="Filter status kartu"
                        >
                            <SelectValue placeholder="Semua status kartu" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status kartu
                            </SelectItem>
                            <SelectItem value="active">Punya RFID</SelectItem>
                            <SelectItem value="none">
                                Belum punya RFID
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <form
                        className="flex w-full items-center gap-2 sm:w-auto sm:max-w-xs sm:min-w-64 sm:flex-1"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search, page: 1 });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama / NIP..."
                            aria-label="Cari nama atau NIP pegawai"
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>

                    {staff.data.length > 0 && (
                        <div className="flex items-center gap-2 sm:ml-auto">
                            <Checkbox
                                id="select-all-staff"
                                checked={
                                    allOnPageSelected
                                        ? true
                                        : someOnPageSelected
                                          ? 'indeterminate'
                                          : false
                                }
                                onCheckedChange={toggleAllOnPage}
                            />
                            <Label
                                htmlFor="select-all-staff"
                                className="cursor-pointer text-sm font-normal text-muted-foreground"
                            >
                                Pilih semua di halaman
                            </Label>
                        </div>
                    )}
                </div>

                <DataTable
                    columns={columns}
                    data={staff.data}
                    loading={loading}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: staff.meta.current_page,
                        lastPage: staff.meta.last_page,
                        perPage: staff.meta.per_page,
                        total: staff.meta.total,
                        from: staff.meta.from,
                        to: staff.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={
                        hasActiveFilters
                            ? {
                                  title: 'Tidak ada pegawai yang cocok',
                                  description:
                                      'Ubah saringan unit, status kartu, atau kata kunci pencarian.',
                                  action: (
                                      <Button
                                          type="button"
                                          variant="outline"
                                          onClick={resetFilters}
                                      >
                                          Reset saringan
                                      </Button>
                                  ),
                              }
                            : {
                                  title: 'Belum ada data pegawai',
                                  description:
                                      'Tambahkan akun pegawai di menu Guru & Staf untuk mulai mendaftarkan kartu RFID.',
                              }
                    }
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
                    registerTarget?.rfid_issued_at
                        ? 'Ganti Kartu RFID'
                        : 'Daftar Kartu RFID'
                }
                description={
                    registerTarget
                        ? `Pegawai: ${registerTarget.name}. Tempelkan kartu RFID pada pembaca atau ketik UID kartu. Kartu RFID lama (jika ada) otomatis dicabut.`
                        : undefined
                }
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
                        ? `Cabut kartu RFID ${revokeTarget.name}?`
                        : 'Cabut kartu RFID?'
                }
                description="Kartu RFID yang dicabut tidak lagi dapat dipakai untuk scan presensi di gerbang."
                confirmLabel="Cabut RFID"
                variant="destructive"
                loading={revoking}
                onConfirm={confirmRevoke}
            />
        </StaffLayout>
    );
}

StaffCardsIndex.layout = (page: ReactNode) => page;
