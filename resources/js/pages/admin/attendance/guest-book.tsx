import { Head, router, useForm } from '@inertiajs/react';
import { LogOut, Plus } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import GuestBookController from '@/actions/App/Http/Controllers/Admin/GuestBookController';
import type { DataTableColumn } from '@/components/app/data-table';
import { CameraCapture } from '@/components/app/camera-capture';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
import { ExportButtons } from '@/components/app/export-buttons';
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

type GuestRow = {
    id: number;
    unit_id: number;
    unit: string;
    visit_date: string;
    visitor_name: string;
    institution: string | null;
    phone: string | null;
    purpose: string;
    meet_with: string | null;
    arrived_at: string;
    left_at: string | null;
    notes: string | null;
    recorded_by: string | null;
    photo_url: string | null;
};

type Props = {
    entries: PaginatedResource<GuestRow>;
    units: { id: number; code: string; name: string }[];
    defaults: {
        visit_date: string;
        arrived_at: string;
    };
    filters: {
        unit_id: number | null;
        date: string;
        search: string;
    };
};

export default function GuestBookIndex({
    entries,
    units,
    defaults,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<GuestRow | null>(null);
    const [checkingOut, setCheckingOut] = useState<GuestRow | null>(null);

    const form = useForm({
        unit_id: String(filters.unit_id ?? units[0]?.id ?? ''),
        visit_date: defaults.visit_date,
        visitor_name: '',
        institution: '',
        phone: '',
        purpose: '',
        meet_with: '',
        arrived_at: defaults.arrived_at,
        left_at: '',
        notes: '',
        photo: null as File | null,
    });

    const checkoutForm = useForm({
        left_at: defaults.arrived_at,
    });

    const applyFilters = (next: {
        date?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextDate = next.date ?? filters.date;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            GuestBookController.index.url({
                query: {
                    unit_id: filters.unit_id ?? undefined,
                    date: nextDate !== '' ? nextDate : undefined,
                    search: nextSearch !== '' ? nextSearch : undefined,
                    page: next.page,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openCreate = (): void => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        form.setData({
            unit_id: String(filters.unit_id ?? units[0]?.id ?? ''),
            visit_date: defaults.visit_date,
            visitor_name: '',
            institution: '',
            phone: '',
            purpose: '',
            meet_with: '',
            arrived_at: defaults.arrived_at,
            left_at: '',
            notes: '',
            photo: null,
        });
        setDialogOpen(true);
    };

    const openEdit = (row: GuestRow): void => {
        setEditing(row);
        form.clearErrors();
        form.setData({
            unit_id: String(row.unit_id),
            visit_date: row.visit_date,
            visitor_name: row.visitor_name,
            institution: row.institution ?? '',
            phone: row.phone ?? '',
            purpose: row.purpose,
            meet_with: row.meet_with ?? '',
            arrived_at: row.arrived_at,
            left_at: row.left_at ?? '',
            notes: row.notes ?? '',
            photo: null,
        });
        setDialogOpen(true);
    };

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        const url = editing
            ? GuestBookController.update.url(editing.id)
            : GuestBookController.store.url();
        // Unggahan foto butuh multipart: ubah data dikirim POST dengan _method=PUT.
        form.transform((data) =>
            editing ? { ...data, _method: 'put' } : data,
        );
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setDialogOpen(false),
        });
    };

    const submitCheckout = (event: FormEvent): void => {
        event.preventDefault();
        if (!checkingOut) {
            return;
        }

        checkoutForm.post(GuestBookController.checkout.url(checkingOut.id), {
            preserveScroll: true,
            onSuccess: () => setCheckingOut(null),
        });
    };

    const columns: DataTableColumn<GuestRow>[] = [
        {
            key: 'visit_date',
            label: 'Tanggal & Jam',
            render: (row) => (
                <div className="tabular-nums">
                    <div className="font-medium text-foreground">
                        <DateText value={row.visit_date} />
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.arrived_at}
                        {row.left_at ? ` – ${row.left_at}` : ' – …'}
                    </div>
                </div>
            ),
        },
        {
            key: 'visitor_name',
            label: 'Tamu',
            render: (row) => (
                <div className="flex items-center gap-3">
                    {row.photo_url ? (
                        <a
                            href={row.photo_url}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <img
                                src={row.photo_url}
                                alt={`Foto ${row.visitor_name}`}
                                className="size-10 rounded-md object-cover"
                                loading="lazy"
                            />
                        </a>
                    ) : (
                        <div className="size-10 rounded-md bg-muted" />
                    )}
                    <div>
                        <div className="font-medium text-foreground">
                            {row.visitor_name}
                        </div>
                        {(row.institution || row.phone) && (
                            <div className="text-xs text-muted-foreground">
                                {[row.institution, row.phone]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </div>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'purpose',
            label: 'Keperluan',
            render: (row) => (
                <div>
                    <div className="text-sm text-foreground">{row.purpose}</div>
                    {row.meet_with && (
                        <div className="text-xs text-muted-foreground">
                            Menemui: {row.meet_with}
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
            key: 'status',
            label: 'Status',
            render: (row) => (
                <StatusBadge variant={row.left_at ? 'muted' : 'success'}>
                    {row.left_at ? 'Selesai' : 'Berkunjung'}
                </StatusBadge>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => (
                <RowActions
                    itemName={row.visitor_name}
                    onEdit={() => openEdit(row)}
                    onDelete={() =>
                        router.delete(GuestBookController.destroy.url(row.id), {
                            preserveScroll: true,
                        })
                    }
                    deleteTitle="Hapus catatan tamu?"
                >
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                disabled={row.left_at !== null}
                                aria-label={`Catat jam keluar ${row.visitor_name}`}
                                onClick={() => {
                                    checkoutForm.setData(
                                        'left_at',
                                        defaults.arrived_at,
                                    );
                                    checkoutForm.clearErrors();
                                    setCheckingOut(row);
                                }}
                            >
                                <LogOut className="size-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Catat jam keluar</TooltipContent>
                    </Tooltip>
                </RowActions>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                { title: 'Buku Tamu', href: GuestBookController.index.url() },
            ]}
        >
            <Head title="Buku Tamu" />

            <div className="space-y-6">
                <PageHeader
                    title="Buku Tamu"
                    description="Catat tamu sekolah, instansi, keperluan, serta jam datang dan keluar."
                    actions={
                        <>
                            <ExportButtons current />
                            {
                                <Button type="button" onClick={openCreate}>
                                    <Plus className="size-4" />
                                    Catat tamu
                                </Button>
                            }
                        </>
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
                            placeholder="Cari nama tamu, instansi, atau keperluan"
                            aria-label="Cari buku tamu"
                        />
                    </form>

                    <div className="w-44">
                        <DateInput
                            aria-label="Saring tanggal kunjungan"
                            value={filters.date}
                            onChange={(e) =>
                                applyFilters({ date: e.target.value })
                            }
                        />
                    </div>
                </div>

                <DataTable
                    columns={columns}
                    data={entries.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: entries.meta.current_page,
                        lastPage: entries.meta.last_page,
                        perPage: entries.meta.per_page,
                        total: entries.meta.total,
                        from: entries.meta.from,
                        to: entries.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada catatan tamu',
                        description:
                            'Catat kunjungan tamu sekolah untuk menyimpan riwayat kedatangan dan keperluan.',
                        action: (
                            <Button type="button" onClick={openCreate}>
                                <Plus className="size-4" />
                                Catat tamu
                            </Button>
                        ),
                    }}
                />
            </div>

            <FormDialog
                open={dialogOpen}
                onOpenChange={setDialogOpen}
                title={editing ? 'Ubah catatan tamu' : 'Catat kunjungan tamu'}
                submitLabel={editing ? 'Simpan perubahan' : 'Simpan'}
                processing={form.processing}
                onSubmit={submit}
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="gb-unit">Unit</Label>
                            <Select
                                value={form.data.unit_id}
                                onValueChange={(v) =>
                                    form.setData('unit_id', v)
                                }
                            >
                                <SelectTrigger id="gb-unit">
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
                            <Label htmlFor="gb-date">Tanggal kunjungan</Label>
                            <DateInput
                                id="gb-date"
                                value={form.data.visit_date}
                                onChange={(e) =>
                                    form.setData('visit_date', e.target.value)
                                }
                            />
                            <InputError message={form.errors.visit_date} />
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="gb-name">Nama tamu</Label>
                        <Input
                            id="gb-name"
                            value={form.data.visitor_name}
                            onChange={(e) =>
                                form.setData('visitor_name', e.target.value)
                            }
                        />
                        <InputError message={form.errors.visitor_name} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="gb-inst">Instansi (opsional)</Label>
                            <Input
                                id="gb-inst"
                                value={form.data.institution}
                                onChange={(e) =>
                                    form.setData('institution', e.target.value)
                                }
                            />
                            <InputError message={form.errors.institution} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="gb-phone">No. HP (opsional)</Label>
                            <Input
                                id="gb-phone"
                                value={form.data.phone}
                                onChange={(e) =>
                                    form.setData('phone', e.target.value)
                                }
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="gb-purpose">Keperluan</Label>
                        <Input
                            id="gb-purpose"
                            value={form.data.purpose}
                            onChange={(e) =>
                                form.setData('purpose', e.target.value)
                            }
                        />
                        <InputError message={form.errors.purpose} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="gb-meet">Menemui (opsional)</Label>
                        <Input
                            id="gb-meet"
                            value={form.data.meet_with}
                            onChange={(e) =>
                                form.setData('meet_with', e.target.value)
                            }
                        />
                        <InputError message={form.errors.meet_with} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="gb-arrived">Jam datang</Label>
                            <TimeInput
                                id="gb-arrived"
                                value={form.data.arrived_at}
                                onChange={(v) => form.setData('arrived_at', v)}
                            />
                            <InputError message={form.errors.arrived_at} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="gb-left">
                                Jam keluar (opsional)
                            </Label>
                            <TimeInput
                                id="gb-left"
                                value={form.data.left_at}
                                onChange={(v) => form.setData('left_at', v)}
                            />
                            <InputError message={form.errors.left_at} />
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="gb-notes">Catatan (opsional)</Label>
                        <Input
                            id="gb-notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                        />
                        <InputError message={form.errors.notes} />
                    </div>

                    <div>
                        <CameraCapture
                            key={editing?.id ?? 'new'}
                            label="Foto wajah tamu (opsional)"
                            currentUrl={editing?.photo_url}
                            onChange={(file) => form.setData('photo', file)}
                        />
                        <InputError message={form.errors.photo} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={checkingOut !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCheckingOut(null);
                    }
                }}
                title={
                    checkingOut
                        ? `Catat jam keluar · ${checkingOut.visitor_name}`
                        : 'Catat jam keluar'
                }
                submitLabel="Simpan jam keluar"
                processing={checkoutForm.processing}
                onSubmit={submitCheckout}
            >
                <div className="space-y-2">
                    <Label htmlFor="gb-checkout-time">Jam keluar</Label>
                    <TimeInput
                        id="gb-checkout-time"
                        value={checkoutForm.data.left_at}
                        onChange={(v) => checkoutForm.setData('left_at', v)}
                    />
                    <InputError message={checkoutForm.errors.left_at} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

GuestBookIndex.layout = (page: ReactNode) => page;
