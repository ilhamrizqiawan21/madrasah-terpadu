import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import JpRateController from '@/actions/App/Http/Controllers/Admin/Accounting/JpRateController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import { StatusBadge } from '@/components/app/status-badge';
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
import type { BreadcrumbItem } from '@/types';

type Option = { value: string; label: string };
type Rate = {
    id: number;
    name: string;
    amount: number;
    is_active: boolean;
    unit_id: number | null;
    unit: string | null;
    employment_status: string | null;
    employment_label: string | null;
};
type Staff = {
    id: number;
    name: string;
    unit_id: number;
    unit: string | null;
    position: string | null;
    hourly_rate: number;
};
type Props = {
    rates: Rate[];
    staffOptions: Staff[];
    unitOptions: Option[];
    employmentOptions: Option[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Akuntansi & Kas', href: JpRateController.index.url() },
    { title: 'Master Tarif JP', href: JpRateController.index.url() },
];

export default function JpRates({
    rates,
    staffOptions,
    unitOptions,
    employmentOptions,
}: Props) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Rate | null>(null);
    const [applyFor, setApplyFor] = useState<Rate | null>(null);

    const form = useForm({
        name: '',
        amount: '0',
        unit_id: 'all',
        employment_status: 'all',
        is_active: true,
    });
    const applyForm = useForm<{ jp_rate_id: number; staff_ids: number[] }>({
        jp_rate_id: 0,
        staff_ids: [],
    });

    const eligible = useMemo(
        () =>
            staffOptions.filter(
                (s) =>
                    applyFor?.unit_id == null || s.unit_id === applyFor.unit_id,
            ),
        [staffOptions, applyFor],
    );

    const openCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({
            name: '',
            amount: '0',
            unit_id: 'all',
            employment_status: 'all',
            is_active: true,
        });
        setOpen(true);
    };
    const openEdit = (r: Rate) => {
        setEditing(r);
        form.clearErrors();
        form.setData({
            name: r.name,
            amount: String(r.amount),
            unit_id: r.unit_id === null ? 'all' : String(r.unit_id),
            employment_status: r.employment_status ?? 'all',
            is_active: r.is_active,
        });
        setOpen(true);
    };
    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            unit_id: d.unit_id === 'all' ? null : Number(d.unit_id),
            employment_status:
                d.employment_status === 'all' ? null : d.employment_status,
            amount: Number(d.amount || 0),
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        };

        if (editing === null) {
            form.post(JpRateController.store.url(), options);
        } else {
            form.put(JpRateController.update.url(editing.id), options);
        }
    };
    const openApply = (r: Rate) => {
        applyForm.clearErrors();
        applyForm.setData({ jp_rate_id: r.id, staff_ids: [] });
        setApplyFor(r);
    };
    const submitApply = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        applyForm.post(JpRateController.apply.url(), {
            preserveScroll: true,
            onSuccess: () => setApplyFor(null),
        });
    };
    const toggle = (id: number, on: boolean) =>
        applyForm.setData(
            'staff_ids',
            on
                ? [...applyForm.data.staff_ids, id]
                : applyForm.data.staff_ids.filter((x) => x !== id),
        );

    const columns: DataTableColumn<Rate>[] = [
        {
            key: 'name',
            label: 'Tarif',
            render: (r) => (
                <div>
                    <div className="font-medium text-foreground">{r.name}</div>
                    <div className="text-xs text-muted-foreground">
                        {[
                            r.unit ?? 'Semua unit',
                            r.employment_label ?? 'Semua status',
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </div>
                </div>
            ),
        },
        {
            key: 'amount',
            label: 'Per JP',
            align: 'right',
            render: (r) => <MoneyText amount={r.amount} />,
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) => (
                <StatusBadge variant={r.is_active ? 'success' : 'muted'}>
                    {r.is_active ? 'Aktif' : 'Nonaktif'}
                </StatusBadge>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            render: (r) => (
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => openEdit(r)}
                    >
                        Ubah
                    </Button>
                    {r.is_active && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => openApply(r)}
                        >
                            <Users className="mr-1.5 size-4" />
                            Terapkan ke pegawai
                        </Button>
                    )}
                    <RowActions
                        itemName={r.name}
                        deleteTitle="Hapus tarif JP?"
                        deleteDescription={`Tarif "${r.name}" dihapus permanen. Tarif per JP pegawai yang sudah diterapkan dan slip yang ada tidak berubah.`}
                        onDelete={() =>
                            router.delete(JpRateController.destroy.url(r.id), {
                                preserveScroll: true,
                            })
                        }
                    />
                </div>
            ),
        },
    ];

    return (
        <StaffLayout breadcrumbs={breadcrumbs}>
            <Head title="Master Tarif JP" />
            <div className="space-y-6">
                <PageHeader
                    title="Master Tarif JP"
                    description="Tetapkan tarif honor per JP menurut unit dan status ikatan kerja; guru yang cocok langsung memakainya, dan draf gaji bulan ini ikut diperbarui. Slip yang sudah dibayar tidak berubah."
                    actions={
                        <Button type="button" onClick={openCreate}>
                            <Plus className="mr-1.5 size-4" />
                            Tambah tarif
                        </Button>
                    }
                />
                <DataTable
                    columns={columns}
                    data={rates}
                    rowKey={(r) => r.id}
                    empty={{
                        title: 'Belum ada tarif JP',
                        description:
                            'Tambahkan tarif seperti "Guru Tetap" atau "Guru Honorer", lalu terapkan ke pegawai.',
                        action: (
                            <Button onClick={openCreate}>Tambah tarif</Button>
                        ),
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={editing ? 'Ubah tarif JP' : 'Tambah tarif JP'}
                onSubmit={submit}
                processing={form.processing}
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="jr-name">Nama tarif</Label>
                    <Input
                        id="jr-name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        placeholder="Misal: Guru Tetap"
                    />
                    {form.errors.name && (
                        <p className="text-xs text-destructive">
                            {form.errors.name}
                        </p>
                    )}
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="jr-amount">Tarif per JP (Rp)</Label>
                        <Input
                            id="jr-amount"
                            inputMode="numeric"
                            value={form.data.amount}
                            onChange={(e) =>
                                form.setData(
                                    'amount',
                                    e.target.value.replace(/\D/g, ''),
                                )
                            }
                        />
                        {form.errors.amount && (
                            <p className="text-xs text-destructive">
                                {form.errors.amount}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label>Unit</Label>
                        <Select
                            value={form.data.unit_id}
                            onValueChange={(v) => form.setData('unit_id', v)}
                        >
                            <SelectTrigger aria-label="Unit">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Semua unit</SelectItem>
                                {unitOptions.map((u) => (
                                    <SelectItem key={u.value} value={u.value}>
                                        {u.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label>Status ikatan kerja</Label>
                        <Select
                            value={form.data.employment_status}
                            onValueChange={(v) =>
                                form.setData('employment_status', v)
                            }
                        >
                            <SelectTrigger aria-label="Status ikatan kerja">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Semua status
                                </SelectItem>
                                {employmentOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">
                            Tarif berlaku otomatis untuk guru yang cocok unit
                            dan statusnya, tanpa perlu diterapkan satu per satu.
                            Tarif yang diisi di profil pegawai tetap
                            didahulukan.
                        </p>
                    </div>
                </div>
                <div className="flex items-center justify-between rounded-md border border-border px-3 py-2">
                    <Label htmlFor="jr-active" className="cursor-pointer">
                        Tarif ini aktif
                    </Label>
                    <Checkbox
                        id="jr-active"
                        checked={form.data.is_active}
                        onCheckedChange={(v) =>
                            form.setData('is_active', v === true)
                        }
                    />
                </div>
            </FormDialog>

            <FormDialog
                open={applyFor !== null}
                onOpenChange={(o) => !o && setApplyFor(null)}
                title={
                    applyFor ? `Terapkan "${applyFor.name}"` : 'Terapkan tarif'
                }
                description="Tarif per JP di profil pegawai terpilih diganti dengan nominal ini."
                onSubmit={submitApply}
                submitLabel="Terapkan"
                processing={applyForm.processing}
            >
                <div className="flex items-center justify-between">
                    <Label>
                        Pegawai ({applyForm.data.staff_ids.length} dipilih)
                    </Label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() =>
                            applyForm.setData(
                                'staff_ids',
                                applyForm.data.staff_ids.length ===
                                    eligible.length
                                    ? []
                                    : eligible.map((s) => s.id),
                            )
                        }
                    >
                        {applyForm.data.staff_ids.length === eligible.length
                            ? 'Kosongkan'
                            : 'Pilih semua'}
                    </Button>
                </div>
                <div className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border">
                    {eligible.map((s) => (
                        <label
                            key={s.id}
                            className="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm"
                        >
                            <Checkbox
                                checked={applyForm.data.staff_ids.includes(
                                    s.id,
                                )}
                                onCheckedChange={(v) =>
                                    toggle(s.id, v === true)
                                }
                            />
                            <span className="flex-1">
                                {s.name}
                                <span className="block text-xs text-muted-foreground">
                                    {s.position ?? '—'} · {s.unit ?? '—'}
                                </span>
                            </span>
                            <MoneyText
                                amount={s.hourly_rate}
                                className="text-xs text-muted-foreground"
                            />
                        </label>
                    ))}
                </div>
                {applyForm.errors.staff_ids && (
                    <p className="text-xs text-destructive">
                        {applyForm.errors.staff_ids}
                    </p>
                )}
                {applyForm.errors.jp_rate_id && (
                    <p className="text-xs text-destructive">
                        {applyForm.errors.jp_rate_id}
                    </p>
                )}
            </FormDialog>
        </StaffLayout>
    );
}
