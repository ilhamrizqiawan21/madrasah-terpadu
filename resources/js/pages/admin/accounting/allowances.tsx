import { Head, router, useForm } from '@inertiajs/react';
import { History, Plus, UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import AllowanceController from '@/actions/App/Http/Controllers/Admin/Accounting/AllowanceController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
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

type TypeRow = {
    id: number;
    name: string;
    default_amount: number;
    source: 'manual' | 'homeroom';
    is_active: boolean;
    unit_id: number | null;
    unit: string | null;
    active_count: number;
    can_delete: boolean;
};

type AssignmentRow = {
    id: number;
    type: string;
    staff: string;
    unit: string | null;
    amount: number;
    custom: boolean;
    can_delete: boolean;
    starts_on: string;
    ends_on: string | null;
    active: boolean;
};

type StaffOption = {
    id: number;
    name: string;
    unit_id: number;
    unit: string | null;
    position: string | null;
};

type Props = {
    types: TypeRow[];
    assignments: AssignmentRow[];
    staffOptions: StaffOption[];
    unitOptions: Option[];
    sources: Record<string, string>;
    history: boolean;
    today: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Akuntansi & Kas', href: AllowanceController.index.url() },
    { title: 'Master Tunjangan', href: AllowanceController.index.url() },
];

const formatDate = (iso: string) => iso.split('-').reverse().join('/');

export default function Allowances({
    types,
    assignments,
    staffOptions,
    unitOptions,
    sources,
    history,
    today,
}: Props) {
    const [typeOpen, setTypeOpen] = useState(false);
    const [editing, setEditing] = useState<TypeRow | null>(null);
    const [assignOpen, setAssignOpen] = useState(false);
    const [ending, setEnding] = useState<AssignmentRow | null>(null);
    const [editingAssign, setEditingAssign] = useState<AssignmentRow | null>(
        null,
    );
    const editForm = useForm({ amount: '', starts_on: today, ends_on: '' });

    const typeForm = useForm({
        name: '',
        default_amount: '0',
        source: 'manual',
        unit_id: 'all',
        is_active: true,
    });
    const assignForm = useForm<{
        allowance_type_id: string;
        staff_ids: number[];
        amount: string;
        starts_on: string;
        ends_on: string;
    }>({
        allowance_type_id: '',
        staff_ids: [],
        amount: '',
        starts_on: today,
        ends_on: '',
    });
    const endForm = useForm({ ends_on: today });

    const manualTypes = types.filter(
        (t) => t.source === 'manual' && t.is_active,
    );
    const selectedType = manualTypes.find(
        (t) => String(t.id) === assignForm.data.allowance_type_id,
    );
    const eligibleStaff = useMemo(
        () =>
            staffOptions.filter(
                (s) =>
                    selectedType?.unit_id == null ||
                    s.unit_id === selectedType.unit_id,
            ),
        [staffOptions, selectedType],
    );

    const openTypeCreate = () => {
        setEditing(null);
        typeForm.clearErrors();
        typeForm.setData({
            name: '',
            default_amount: '0',
            source: 'manual',
            unit_id: 'all',
            is_active: true,
        });
        setTypeOpen(true);
    };

    const openTypeEdit = (t: TypeRow) => {
        setEditing(t);
        typeForm.clearErrors();
        typeForm.setData({
            name: t.name,
            default_amount: String(t.default_amount),
            source: t.source,
            unit_id: t.unit_id === null ? 'all' : String(t.unit_id),
            is_active: t.is_active,
        });
        setTypeOpen(true);
    };

    const submitType = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        typeForm.transform((d) => ({
            ...d,
            unit_id: d.unit_id === 'all' ? null : Number(d.unit_id),
            default_amount: Number(d.default_amount || 0),
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => setTypeOpen(false),
        };

        if (editing === null) {
            typeForm.post(AllowanceController.storeType.url(), options);
        } else {
            typeForm.put(
                AllowanceController.updateType.url(editing.id),
                options,
            );
        }
    };

    const openAssign = (typeId?: number) => {
        assignForm.clearErrors();
        assignForm.setData({
            allowance_type_id: typeId ? String(typeId) : '',
            staff_ids: [],
            amount: '',
            starts_on: today,
            ends_on: '',
        });
        setAssignOpen(true);
    };

    const submitAssign = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        assignForm.transform((d) => ({
            ...d,
            amount: d.amount === '' ? null : Number(d.amount),
            ends_on: d.ends_on === '' ? null : d.ends_on,
        }));
        assignForm.post(AllowanceController.assign.url(), {
            preserveScroll: true,
            onSuccess: () => setAssignOpen(false),
        });
    };

    const submitEdit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();

        if (editingAssign === null) {
            return;
        }

        editForm.transform((d) => ({
            amount: d.amount === '' ? null : Number(d.amount),
            starts_on: d.starts_on,
            ends_on: d.ends_on === '' ? null : d.ends_on,
        }));
        editForm.put(
            AllowanceController.updateAssignment.url(editingAssign.id),
            {
                preserveScroll: true,
                onSuccess: () => setEditingAssign(null),
            },
        );
    };

    const submitEnd = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();

        if (ending === null) {
            return;
        }

        endForm.post(AllowanceController.end.url(ending.id), {
            preserveScroll: true,
            onSuccess: () => setEnding(null),
        });
    };

    const toggleStaff = (id: number, checked: boolean) =>
        assignForm.setData(
            'staff_ids',
            checked
                ? [...assignForm.data.staff_ids, id]
                : assignForm.data.staff_ids.filter((x) => x !== id),
        );

    const typeColumns: DataTableColumn<TypeRow>[] = [
        {
            key: 'name',
            label: 'Jenis tunjangan',
            render: (t) => (
                <div>
                    <div className="font-medium text-foreground">{t.name}</div>
                    <div className="text-xs text-muted-foreground">
                        {sources[t.source]} · {t.unit ?? 'Semua unit'}
                    </div>
                </div>
            ),
        },
        {
            key: 'amount',
            label: 'Nominal bawaan',
            align: 'right',
            render: (t) => <MoneyText amount={t.default_amount} />,
        },
        {
            key: 'count',
            label: 'Penerima aktif',
            align: 'right',
            render: (t) =>
                t.source === 'homeroom' ? (
                    <span className="text-muted-foreground">Otomatis</span>
                ) : (
                    t.active_count
                ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (t) => (
                <StatusBadge variant={t.is_active ? 'success' : 'muted'}>
                    {t.is_active ? 'Aktif' : 'Nonaktif'}
                </StatusBadge>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            render: (t) => (
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => openTypeEdit(t)}
                    >
                        Ubah
                    </Button>
                    {t.source === 'manual' && t.is_active && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => openAssign(t.id)}
                        >
                            Tugaskan
                        </Button>
                    )}
                    {t.can_delete && (
                        <RowActions
                            itemName={t.name}
                            deleteTitle="Hapus jenis tunjangan?"
                            deleteDescription={`Jenis "${t.name}" belum pernah dipakai dan akan dihapus permanen.`}
                            onDelete={() =>
                                router.delete(
                                    AllowanceController.destroyType.url(t.id),
                                    { preserveScroll: true },
                                )
                            }
                        />
                    )}
                </div>
            ),
        },
    ];

    const assignmentColumns: DataTableColumn<AssignmentRow>[] = [
        {
            key: 'staff',
            label: 'Pegawai',
            render: (a) => (
                <div>
                    <div className="font-medium text-foreground">{a.staff}</div>
                    <div className="text-xs text-muted-foreground">
                        {a.unit ?? '—'}
                    </div>
                </div>
            ),
        },
        { key: 'type', label: 'Tunjangan', render: (a) => a.type },
        {
            key: 'amount',
            label: 'Nominal',
            align: 'right',
            render: (a) => (
                <div>
                    <MoneyText amount={a.amount} />
                    {a.custom && (
                        <div className="text-xs text-muted-foreground">
                            Nominal khusus
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'period',
            label: 'Berlaku',
            className: 'whitespace-nowrap',
            render: (a) =>
                `${formatDate(a.starts_on)} – ${a.ends_on ? formatDate(a.ends_on) : 'sekarang'}`,
        },
        {
            key: 'status',
            label: 'Status',
            render: (a) => (
                <StatusBadge variant={a.active ? 'success' : 'muted'}>
                    {a.active ? 'Berjalan' : 'Selesai'}
                </StatusBadge>
            ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (a) => (
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => {
                            editForm.clearErrors();
                            editForm.setData({
                                amount: a.custom ? String(a.amount) : '',
                                starts_on: a.starts_on,
                                ends_on: a.ends_on ?? '',
                            });
                            setEditingAssign(a);
                        }}
                    >
                        Ubah
                    </Button>
                    {a.active && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                endForm.clearErrors();
                                endForm.setData('ends_on', today);
                                setEnding(a);
                            }}
                        >
                            Akhiri
                        </Button>
                    )}
                    {a.can_delete && (
                        <RowActions
                            itemName={`${a.type} ${a.staff}`}
                            deleteTitle="Hapus penugasan?"
                            deleteDescription={`Penugasan ${a.type} untuk ${a.staff} dihapus permanen. Gunakan Akhiri bila hanya ingin menghentikan.`}
                            onDelete={() =>
                                router.delete(
                                    AllowanceController.destroyAssignment.url(
                                        a.id,
                                    ),
                                    { preserveScroll: true },
                                )
                            }
                        />
                    )}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout breadcrumbs={breadcrumbs}>
            <Head title="Master Tunjangan" />
            <div className="space-y-8">
                <PageHeader
                    title="Master Tunjangan"
                    description="Tetapkan jenis tunjangan (wali kelas, bendahara, dan lainnya) lalu tugaskan ke pegawai. Rinciannya masuk ke draf slip gaji."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => openAssign()}
                                disabled={manualTypes.length === 0}
                            >
                                <UserPlus className="mr-1.5 size-4" />
                                Tugaskan ke pegawai
                            </Button>
                            <Button type="button" onClick={openTypeCreate}>
                                <Plus className="mr-1.5 size-4" />
                                Tambah jenis
                            </Button>
                        </div>
                    }
                />

                <section className="space-y-3">
                    <h2 className="text-base font-semibold text-foreground">
                        Jenis tunjangan
                    </h2>
                    <DataTable
                        columns={typeColumns}
                        data={types}
                        rowKey={(t) => t.id}
                        empty={{
                            title: 'Belum ada jenis tunjangan',
                            description:
                                'Tambahkan jenis seperti Wali Kelas atau Bendahara, lalu tugaskan ke pegawai.',
                            action: (
                                <Button onClick={openTypeCreate}>
                                    Tambah jenis
                                </Button>
                            ),
                        }}
                    />
                </section>

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-base font-semibold text-foreground">
                            {history
                                ? 'Riwayat penugasan'
                                : 'Penugasan berjalan'}
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.get(
                                    AllowanceController.index.url(),
                                    history ? {} : { riwayat: 1 },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <History className="mr-1.5 size-4" />
                            {history
                                ? 'Hanya yang berjalan'
                                : 'Tampilkan riwayat'}
                        </Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Tunjangan berlaku untuk bulan gaji yang bersinggungan
                        dengan masa berlakunya. Penugasan yang salah input bisa
                        diubah atau dihapus selama belum tercatat di slip yang
                        dibayar; selebihnya cukup diakhiri agar riwayat tetap
                        utuh. Setelah mengubah penugasan, tekan “Ambil
                        tunjangan” di Penggajian untuk memperbarui draf bulan
                        berjalan.
                    </p>
                    <DataTable
                        columns={assignmentColumns}
                        data={assignments}
                        rowKey={(a) => a.id}
                        empty={{
                            title: history
                                ? 'Belum ada riwayat penugasan'
                                : 'Belum ada penugasan berjalan',
                            description:
                                'Tunjangan wali kelas tidak tampil di sini karena diberikan otomatis.',
                        }}
                    />
                </section>
            </div>

            <FormDialog
                open={typeOpen}
                onOpenChange={setTypeOpen}
                title={
                    editing ? 'Ubah jenis tunjangan' : 'Tambah jenis tunjangan'
                }
                description="Perubahan nominal hanya berlaku untuk slip yang dibuat atau diambil ulang sesudahnya."
                onSubmit={submitType}
                processing={typeForm.processing}
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="al-name">Nama tunjangan</Label>
                    <Input
                        id="al-name"
                        value={typeForm.data.name}
                        onChange={(e) =>
                            typeForm.setData('name', e.target.value)
                        }
                        placeholder="Misal: Wali Kelas"
                    />
                    {typeForm.errors.name && (
                        <p className="text-xs text-destructive">
                            {typeForm.errors.name}
                        </p>
                    )}
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="al-amount">Nominal bawaan (Rp)</Label>
                        <Input
                            id="al-amount"
                            inputMode="numeric"
                            value={typeForm.data.default_amount}
                            onChange={(e) =>
                                typeForm.setData(
                                    'default_amount',
                                    e.target.value.replace(/\D/g, ''),
                                )
                            }
                        />
                        {typeForm.errors.default_amount && (
                            <p className="text-xs text-destructive">
                                {typeForm.errors.default_amount}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label>Cara pemberian</Label>
                        <Select
                            value={typeForm.data.source}
                            onValueChange={(v) => typeForm.setData('source', v)}
                        >
                            <SelectTrigger aria-label="Cara pemberian">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {Object.entries(sources).map(([k, label]) => (
                                    <SelectItem key={k} value={k}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {typeForm.errors.source && (
                            <p className="text-xs text-destructive">
                                {typeForm.errors.source}
                            </p>
                        )}
                    </div>
                </div>
                <div className="grid gap-1.5">
                    <Label>Unit</Label>
                    <Select
                        value={typeForm.data.unit_id}
                        onValueChange={(v) => typeForm.setData('unit_id', v)}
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
                    {typeForm.errors.unit_id && (
                        <p className="text-xs text-destructive">
                            {typeForm.errors.unit_id}
                        </p>
                    )}
                </div>
                {typeForm.data.source === 'homeroom' && (
                    <p className="rounded-md border border-border bg-muted/40 p-3 text-sm text-muted-foreground">
                        Diberikan otomatis kepada guru yang menjadi wali kelas
                        rombel aktif di tahun ajaran aktif, satu kali per orang
                        walau memegang beberapa rombel.
                    </p>
                )}
                <div className="flex items-center justify-between rounded-md border border-border px-3 py-2">
                    <Label htmlFor="al-active" className="cursor-pointer">
                        Jenis ini aktif
                    </Label>
                    <Checkbox
                        id="al-active"
                        checked={typeForm.data.is_active}
                        onCheckedChange={(v) =>
                            typeForm.setData('is_active', v === true)
                        }
                    />
                </div>
            </FormDialog>

            <FormDialog
                open={assignOpen}
                onOpenChange={setAssignOpen}
                title="Tugaskan tunjangan ke pegawai"
                description="Pilih jenis dan satu atau beberapa pegawai sekaligus."
                onSubmit={submitAssign}
                submitLabel="Tugaskan"
                processing={assignForm.processing}
            >
                <div className="grid gap-1.5">
                    <Label>Jenis tunjangan</Label>
                    <Select
                        value={assignForm.data.allowance_type_id}
                        onValueChange={(v) => {
                            assignForm.setData((p) => ({
                                ...p,
                                allowance_type_id: v,
                                staff_ids: [],
                            }));
                        }}
                    >
                        <SelectTrigger aria-label="Jenis tunjangan">
                            <SelectValue placeholder="Pilih jenis" />
                        </SelectTrigger>
                        <SelectContent>
                            {manualTypes.map((t) => (
                                <SelectItem key={t.id} value={String(t.id)}>
                                    {t.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {assignForm.errors.allowance_type_id && (
                        <p className="text-xs text-destructive">
                            {assignForm.errors.allowance_type_id}
                        </p>
                    )}
                </div>
                <div className="grid gap-1.5">
                    <Label>
                        Pegawai ({assignForm.data.staff_ids.length} dipilih)
                    </Label>
                    <div className="max-h-56 divide-y divide-border overflow-y-auto rounded-md border border-border">
                        {selectedType === undefined ? (
                            <p className="p-3 text-sm text-muted-foreground">
                                Pilih jenis tunjangan dulu.
                            </p>
                        ) : (
                            eligibleStaff.map((s) => (
                                <label
                                    key={s.id}
                                    className="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm"
                                >
                                    <Checkbox
                                        checked={assignForm.data.staff_ids.includes(
                                            s.id,
                                        )}
                                        onCheckedChange={(v) =>
                                            toggleStaff(s.id, v === true)
                                        }
                                    />
                                    <span className="flex-1">
                                        {s.name}
                                        <span className="block text-xs text-muted-foreground">
                                            {s.position ?? '—'} ·{' '}
                                            {s.unit ?? '—'}
                                        </span>
                                    </span>
                                </label>
                            ))
                        )}
                    </div>
                    {assignForm.errors.staff_ids && (
                        <p className="text-xs text-destructive">
                            {assignForm.errors.staff_ids}
                        </p>
                    )}
                </div>
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="as-amount">Nominal khusus (Rp)</Label>
                        <Input
                            id="as-amount"
                            inputMode="numeric"
                            value={assignForm.data.amount}
                            placeholder={
                                selectedType
                                    ? String(selectedType.default_amount)
                                    : 'Bawaan'
                            }
                            onChange={(e) =>
                                assignForm.setData(
                                    'amount',
                                    e.target.value.replace(/\D/g, ''),
                                )
                            }
                        />
                        {assignForm.errors.amount && (
                            <p className="text-xs text-destructive">
                                {assignForm.errors.amount}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="as-start">Mulai</Label>
                        <DateInput
                            id="as-start"
                            value={assignForm.data.starts_on}
                            onChange={(e) =>
                                assignForm.setData('starts_on', e.target.value)
                            }
                        />
                        {assignForm.errors.starts_on && (
                            <p className="text-xs text-destructive">
                                {assignForm.errors.starts_on}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="as-end">Akhir (opsional)</Label>
                        <DateInput
                            id="as-end"
                            value={assignForm.data.ends_on}
                            onChange={(e) =>
                                assignForm.setData('ends_on', e.target.value)
                            }
                        />
                        {assignForm.errors.ends_on && (
                            <p className="text-xs text-destructive">
                                {assignForm.errors.ends_on}
                            </p>
                        )}
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={editingAssign !== null}
                onOpenChange={(o) => !o && setEditingAssign(null)}
                title="Ubah penugasan"
                description={
                    editingAssign
                        ? `${editingAssign.type} untuk ${editingAssign.staff}. Kosongkan nominal untuk memakai nominal bawaan jenis.`
                        : undefined
                }
                onSubmit={submitEdit}
                processing={editForm.processing}
            >
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="ea-amount">Nominal khusus (Rp)</Label>
                        <Input
                            id="ea-amount"
                            inputMode="numeric"
                            value={editForm.data.amount}
                            onChange={(e) =>
                                editForm.setData(
                                    'amount',
                                    e.target.value.replace(/\D/g, ''),
                                )
                            }
                        />
                        {editForm.errors.amount && (
                            <p className="text-xs text-destructive">
                                {editForm.errors.amount}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ea-start">Mulai</Label>
                        <DateInput
                            id="ea-start"
                            value={editForm.data.starts_on}
                            onChange={(e) =>
                                editForm.setData('starts_on', e.target.value)
                            }
                        />
                        {editForm.errors.starts_on && (
                            <p className="text-xs text-destructive">
                                {editForm.errors.starts_on}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ea-end">Akhir (opsional)</Label>
                        <DateInput
                            id="ea-end"
                            value={editForm.data.ends_on}
                            onChange={(e) =>
                                editForm.setData('ends_on', e.target.value)
                            }
                        />
                        {editForm.errors.ends_on && (
                            <p className="text-xs text-destructive">
                                {editForm.errors.ends_on}
                            </p>
                        )}
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={ending !== null}
                onOpenChange={(o) => !o && setEnding(null)}
                title="Akhiri penugasan"
                description={
                    ending
                        ? `${ending.type} untuk ${ending.staff}. Riwayat tetap tersimpan.`
                        : undefined
                }
                onSubmit={submitEnd}
                submitLabel="Akhiri"
                processing={endForm.processing}
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="end-date">Berlaku sampai</Label>
                    <DateInput
                        id="end-date"
                        value={endForm.data.ends_on}
                        onChange={(e) =>
                            endForm.setData('ends_on', e.target.value)
                        }
                    />
                    {endForm.errors.ends_on && (
                        <p className="text-xs text-destructive">
                            {endForm.errors.ends_on}
                        </p>
                    )}
                </div>
            </FormDialog>
        </StaffLayout>
    );
}
