import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Power, Star } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CashBoxController from '@/actions/App/Http/Controllers/Admin/Accounting/CashBoxController';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import type { BreadcrumbItem } from '@/types';

type Option = { value: string; label: string };

type Row = {
    id: number;
    unit_id: number;
    unit_name: string;
    unit_code: string;
    kind: 'cash' | 'bank' | 'gateway';
    kind_label: string;
    name: string;
    bank_name: string | null;
    account_number: string | null;
    ledger_account: string | null;
    balance: number;
    is_active: boolean;
    is_default: boolean;
    used: boolean;
};

type Props = {
    rows: Row[];
    filters: { search: string; unit: number | null; kind: string | null };
    unitScoped: boolean;
    unitOptions: Option[];
    kindOptions: Option[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Akuntansi & Kas', href: CashBoxController.index.url() },
    { title: 'Rekening Kas', href: CashBoxController.index.url() },
];

export default function CashBoxes({
    rows,
    filters,
    unitScoped,
    unitOptions,
    kindOptions,
}: Props) {
    const defaultUnitId =
        filters.unit !== null
            ? String(filters.unit)
            : (unitOptions[0]?.value ?? '');

    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Row | null>(null);
    const [search, setSearch] = useState(filters.search);

    const form = useForm<{
        unit_id: string;
        kind: 'cash' | 'bank' | 'gateway';
        name: string;
        bank_name: string;
        account_number: string;
        is_active: boolean;
        is_default: boolean;
    }>({
        unit_id: defaultUnitId,
        kind: 'bank',
        name: '',
        bank_name: '',
        account_number: '',
        is_active: true,
        is_default: false,
    });

    const applyFilter = (next: Partial<typeof filters>) => {
        const merged = { ...filters, ...next };
        router.get(
            CashBoxController.index.url(),
            {
                ...(merged.unit !== null ? { unit: merged.unit } : {}),
                ...(merged.kind ? { kind: merged.kind } : {}),
                ...(merged.search ? { search: merged.search } : {}),
            },
            { preserveState: true, replace: true },
        );
    };

    const openCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({
            unit_id: defaultUnitId,
            kind: 'bank',
            name: '',
            bank_name: '',
            account_number: '',
            is_active: true,
            is_default: false,
        });
        setOpen(true);
    };

    const openEdit = (row: Row) => {
        setEditing(row);
        form.clearErrors();
        form.setData({
            unit_id: String(row.unit_id),
            kind: row.kind,
            name: row.name,
            bank_name: row.bank_name ?? '',
            account_number: row.account_number ?? '',
            is_active: row.is_active,
            is_default: row.is_default,
        });
        setOpen(true);
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        };
        if (editing === null) {
            form.post(CashBoxController.store.url(), options);
        } else {
            form.put(CashBoxController.update.url(editing.id), options);
        }
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'name',
            label: 'Nama rekening',
            render: (r) => (
                <div>
                    <div className="font-medium text-foreground">{r.name}</div>
                    {!unitScoped && (
                        <div className="text-xs text-muted-foreground">
                            {r.unit_code} — {r.unit_name}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'kind',
            label: 'Jenis',
            render: (r) => r.kind_label,
        },
        {
            key: 'bank_name',
            label: 'Bank',
            render: (r) => r.bank_name ?? '—',
        },
        {
            key: 'account_number',
            label: 'No. rekening',
            className: 'tabular-nums whitespace-nowrap',
            render: (r) => r.account_number ?? '—',
        },
        {
            key: 'ledger_account',
            label: 'Akun 1-1xx',
            className: 'whitespace-nowrap',
            render: (r) => r.ledger_account ?? '—',
        },
        {
            key: 'balance',
            label: 'Saldo',
            align: 'right',
            render: (r) => <MoneyText amount={r.balance} />,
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
            key: 'is_default',
            label: 'Bawaan',
            render: (r) =>
                r.is_default ? (
                    <StatusBadge variant="default">Bawaan</StatusBadge>
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            render: (r) => (
                <RowActions
                    itemName={r.name}
                    onEdit={() => openEdit(r)}
                    onDelete={
                        r.used || r.is_default
                            ? undefined
                            : () =>
                                  router.delete(
                                      CashBoxController.destroy.url(r.id),
                                      { preserveScroll: true },
                                  )
                    }
                    deleteTitle="Hapus rekening kas?"
                    deleteDescription={`Rekening "${r.name}" beserta akun aset ${r.ledger_account ?? ''} akan dihapus permanen.`}
                >
                    {!r.is_default && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Jadikan ${r.name} bawaan`}
                                    onClick={() =>
                                        router.patch(
                                            CashBoxController.setDefault.url(
                                                r.id,
                                            ),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Star
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Jadikan bawaan</TooltipContent>
                        </Tooltip>
                    )}
                    {(r.used || r.is_default) && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled={r.is_default}
                                    aria-label={
                                        r.is_default
                                            ? 'Rekening bawaan tidak bisa dinonaktifkan'
                                            : r.is_active
                                              ? `Nonaktifkan ${r.name}`
                                              : `Aktifkan ${r.name}`
                                    }
                                    onClick={() =>
                                        router.patch(
                                            CashBoxController.toggleActive.url(
                                                r.id,
                                            ),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Power
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                {r.is_default
                                    ? 'Rekening bawaan tidak bisa dinonaktifkan'
                                    : r.is_active
                                      ? 'Nonaktifkan rekening'
                                      : 'Aktifkan rekening'}
                            </TooltipContent>
                        </Tooltip>
                    )}
                </RowActions>
            ),
        },
    ];

    return (
        <StaffLayout breadcrumbs={breadcrumbs}>
            <Head title="Rekening Kas" />
            <div className="space-y-6">
                <PageHeader
                    title="Rekening Kas"
                    description="Kelola rekening kas tunai, bank unit, dan gateway beserta akun aset 1-1xx."
                    actions={
                        <Button onClick={openCreate}>
                            <Plus className="mr-1.5 size-4" />
                            Tambah rekening
                        </Button>
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    {!unitScoped && (
                        <Select
                            value={
                                filters.unit !== null
                                    ? String(filters.unit)
                                    : 'all'
                            }
                            onValueChange={(v) =>
                                applyFilter({
                                    unit: v === 'all' ? null : Number(v),
                                })
                            }
                        >
                            <SelectTrigger
                                className="w-56"
                                aria-label="Saring unit"
                            >
                                <SelectValue placeholder="Semua unit" />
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
                    )}

                    <Select
                        value={filters.kind ?? 'all'}
                        onValueChange={(v) =>
                            applyFilter({ kind: v === 'all' ? null : v })
                        }
                    >
                        <SelectTrigger
                            className="w-48"
                            aria-label="Saring jenis rekening"
                        >
                            <SelectValue placeholder="Semua jenis" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua jenis</SelectItem>
                            {kindOptions.map((k) => (
                                <SelectItem key={k.value} value={k.value}>
                                    {k.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <form
                        className="flex flex-1 items-center gap-2 sm:max-w-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter({ search });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama, bank, atau nomor"
                            aria-label="Cari rekening"
                        />
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.id}
                    empty={{
                        title: 'Belum ada rekening kas',
                        description:
                            'Tambahkan rekening kas atau bank untuk unit ini.',
                        action: (
                            <Button onClick={openCreate}>
                                Tambah rekening
                            </Button>
                        ),
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={
                    editing === null
                        ? 'Tambah rekening kas'
                        : 'Ubah rekening kas'
                }
                onSubmit={submit}
                processing={form.processing}
                submitLabel={editing === null ? 'Simpan' : 'Simpan perubahan'}
            >
                {editing === null && (
                    <div className="grid gap-1.5">
                        <Label htmlFor="cb-unit">Unit</Label>
                        <Select
                            value={form.data.unit_id}
                            onValueChange={(v) => form.setData('unit_id', v)}
                            disabled={unitScoped}
                        >
                            <SelectTrigger id="cb-unit">
                                <SelectValue placeholder="Pilih unit" />
                            </SelectTrigger>
                            <SelectContent>
                                {unitOptions.map((u) => (
                                    <SelectItem key={u.value} value={u.value}>
                                        {u.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {form.errors.unit_id && (
                            <p className="text-xs text-destructive">
                                {form.errors.unit_id}
                            </p>
                        )}
                    </div>
                )}

                <div className="grid gap-1.5">
                    <Label htmlFor="cb-kind">Jenis rekening</Label>
                    <Select
                        value={form.data.kind}
                        onValueChange={(v) =>
                            form.setData(
                                'kind',
                                v as 'cash' | 'bank' | 'gateway',
                            )
                        }
                        disabled={editing !== null && editing.used}
                    >
                        <SelectTrigger id="cb-kind">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {kindOptions.map((k) => (
                                <SelectItem key={k.value} value={k.value}>
                                    {k.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {form.errors.kind && (
                        <p className="text-xs text-destructive">
                            {form.errors.kind}
                        </p>
                    )}
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="cb-name">Nama rekening</Label>
                    <Input
                        id="cb-name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        placeholder="Misal: BSI Operasional MI"
                    />
                    {form.errors.name && (
                        <p className="text-xs text-destructive">
                            {form.errors.name}
                        </p>
                    )}
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="cb-bank">Nama bank (opsional)</Label>
                        <Input
                            id="cb-bank"
                            value={form.data.bank_name}
                            onChange={(e) =>
                                form.setData('bank_name', e.target.value)
                            }
                            placeholder="Misal: BSI"
                        />
                        {form.errors.bank_name && (
                            <p className="text-xs text-destructive">
                                {form.errors.bank_name}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="cb-accnum">
                            Nomor rekening (opsional)
                        </Label>
                        <Input
                            id="cb-accnum"
                            value={form.data.account_number}
                            onChange={(e) =>
                                form.setData('account_number', e.target.value)
                            }
                            placeholder="Misal: 7123456789"
                        />
                        {form.errors.account_number && (
                            <p className="text-xs text-destructive">
                                {form.errors.account_number}
                            </p>
                        )}
                    </div>
                </div>

                <div className="flex items-center justify-between rounded-md border border-border px-3 py-2">
                    <Label htmlFor="cb-default" className="cursor-pointer">
                        Jadikan rekening bawaan untuk jenis ini
                    </Label>
                    <Checkbox
                        id="cb-default"
                        checked={form.data.is_default}
                        disabled={editing !== null && editing.is_default}
                        onCheckedChange={(v) => {
                            const checked = v === true;
                            form.setData((prev) => ({
                                ...prev,
                                is_default: checked,
                                is_active: checked ? true : prev.is_active,
                            }));
                        }}
                    />
                </div>
                {form.errors.is_default && (
                    <p className="text-xs text-destructive">
                        {form.errors.is_default}
                    </p>
                )}

                <div className="flex items-center justify-between rounded-md border border-border px-3 py-2">
                    <Label htmlFor="cb-active" className="cursor-pointer">
                        Status aktif
                    </Label>
                    <Checkbox
                        id="cb-active"
                        checked={form.data.is_active}
                        disabled={form.data.is_default}
                        onCheckedChange={(v) =>
                            form.setData('is_active', v === true)
                        }
                    />
                </div>
                {form.errors.is_active && (
                    <p className="text-xs text-destructive">
                        {form.errors.is_active}
                    </p>
                )}
            </FormDialog>
        </StaffLayout>
    );
}
