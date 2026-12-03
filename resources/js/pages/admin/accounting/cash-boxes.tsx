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

type ChannelRuleRow = {
    id: number;
    unit_id: number;
    unit_code: string;
    unit_name: string;
    channel: string;
    channel_label: string;
    cash_box_id: number;
    cash_box_name: string;
    cash_box_active: boolean;
};

type UnmappedChannel = {
    unit_id: number;
    unit_code: string;
    unit_name: string;
    channel: string;
    channel_label: string;
    tx_count: number;
};

type CashBoxOption = {
    id: number;
    unit_id: number;
    kind: string;
    name: string;
    is_default: boolean;
};

type Props = {
    rows: Row[];
    channelRules: ChannelRuleRow[];
    unmappedChannels: UnmappedChannel[];
    channelOptions: Option[];
    activeCashBoxesByUnit: Record<number, CashBoxOption[]>;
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
    channelRules,
    unmappedChannels,
    channelOptions,
    activeCashBoxesByUnit,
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
    const [channelOpen, setChannelOpen] = useState(false);
    const [editingChannel, setEditingChannel] = useState<ChannelRuleRow | null>(
        null,
    );

    const firstBoxForUnit = (uId: string): string => {
        const list = activeCashBoxesByUnit[Number(uId)] ?? [];
        const bank = list.find((b) => b.kind === 'bank') ?? list[0];

        return bank ? String(bank.id) : '';
    };

    const channelForm = useForm<{
        unit_id: string;
        channel: string;
        cash_box_id: string;
    }>({
        unit_id: defaultUnitId,
        channel: channelOptions[0]?.value ?? 'bca_va',
        cash_box_id: firstBoxForUnit(defaultUnitId),
    });

    const openChannelCreate = (preset?: {
        unitId?: number;
        channel?: string;
    }) => {
        const targetUnit =
            preset?.unitId !== undefined
                ? String(preset.unitId)
                : defaultUnitId;
        setEditingChannel(null);
        channelForm.clearErrors();
        channelForm.setData({
            unit_id: targetUnit,
            channel: preset?.channel ?? channelOptions[0]?.value ?? 'bca_va',
            cash_box_id: firstBoxForUnit(targetUnit),
        });
        setChannelOpen(true);
    };

    const openChannelEdit = (rule: ChannelRuleRow) => {
        setEditingChannel(rule);
        channelForm.clearErrors();
        channelForm.setData({
            unit_id: String(rule.unit_id),
            channel: rule.channel,
            cash_box_id: String(rule.cash_box_id),
        });
        setChannelOpen(true);
    };

    const submitChannel = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        channelForm.post(CashBoxController.saveChannel.url(), {
            preserveScroll: true,
            onSuccess: () => setChannelOpen(false),
        });
    };

    const channelColumns: DataTableColumn<ChannelRuleRow>[] = [
        {
            key: 'unit',
            label: 'Unit',
            render: (r) => (
                <span className="text-sm font-medium">{r.unit_code}</span>
            ),
        },
        {
            key: 'channel',
            label: 'Kanal Midtrans',
            render: (r) => (
                <div>
                    <div className="font-medium text-foreground">
                        {r.channel_label}
                    </div>
                    <div className="font-mono text-xs text-muted-foreground">
                        {r.channel}
                    </div>
                </div>
            ),
        },
        {
            key: 'cash_box',
            label: 'Rekening tujuan',
            render: (r) => (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm">{r.cash_box_name}</span>
                    {!r.cash_box_active && (
                        <StatusBadge variant="warning">
                            Rekening nonaktif
                        </StatusBadge>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (r) => (
                <RowActions
                    itemName={`${r.unit_code} · ${r.channel_label}`}
                    onEdit={() => openChannelEdit(r)}
                    onDelete={() =>
                        router.delete(
                            CashBoxController.destroyChannel.url(r.id),
                            { preserveScroll: true },
                        )
                    }
                    deleteTitle="Hapus aturan kanal?"
                    deleteDescription={`Aturan kanal ${r.channel_label} untuk unit ${r.unit_code} akan dihapus. Pembayaran berikutnya akan kembali masuk ke rekening bawaan unit.`}
                />
            ),
        },
    ];

    const availableChannelOptions: Option[] = (() => {
        const known = new Set(channelOptions.map((o) => o.value));
        const extra = unmappedChannels
            .filter((u) => !known.has(u.channel))
            .map((u) => ({
                value: u.channel,
                label: `${u.channel_label} (${u.channel})`,
            }));

        return [...channelOptions, ...extra];
    })();

    const selectedUnitBoxes =
        activeCashBoxesByUnit[Number(channelForm.data.unit_id)] ?? [];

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

                <div className="space-y-4 border-t border-border pt-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-base font-semibold text-foreground">
                                Aturan Kanal Midtrans → Rekening
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Arahkan tiap kanal pembayaran online (BCA VA,
                                BNI VA, QRIS, dll.) ke rekening tujuan. Kanal
                                yang belum dipetakan masuk ke rekening bank
                                bawaan unit, dan perubahan hanya berlaku untuk
                                pembayaran berikutnya.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => openChannelCreate()}
                        >
                            <Plus className="mr-1.5 size-4" />
                            Tambah aturan kanal
                        </Button>
                    </div>

                    {unmappedChannels.length > 0 && (
                        <div className="rounded-lg border border-border bg-muted/40 p-4">
                            <div className="mb-2 text-sm font-medium text-foreground">
                                Kanal terdeteksi (belum dipetakan)
                            </div>
                            <div className="divide-y divide-border">
                                {unmappedChannels.map((u) => (
                                    <div
                                        key={`${u.unit_id}-${u.channel}`}
                                        className="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                                    >
                                        <div className="text-sm">
                                            <span className="font-medium text-foreground">
                                                {u.unit_code}
                                            </span>{' '}
                                            · {u.channel_label}{' '}
                                            <span className="font-mono text-xs text-muted-foreground">
                                                ({u.channel})
                                            </span>{' '}
                                            ·{' '}
                                            <span className="text-muted-foreground">
                                                {u.tx_count} transaksi
                                            </span>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            onClick={() =>
                                                openChannelCreate({
                                                    unitId: u.unit_id,
                                                    channel: u.channel,
                                                })
                                            }
                                        >
                                            Petakan
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <DataTable
                        columns={channelColumns}
                        data={channelRules}
                        rowKey={(r) => r.id}
                        empty={{
                            title: 'Belum ada aturan kanal Midtrans',
                            description:
                                'Kanal baru akan muncul di daftar "Kanal terdeteksi" setelah ada pembayaran online masuk, atau Anda dapat menambahkan aturan sekarang.',
                            action: (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => openChannelCreate()}
                                >
                                    Tambah aturan kanal
                                </Button>
                            ),
                        }}
                    />
                </div>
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

            <FormDialog
                open={channelOpen}
                onOpenChange={setChannelOpen}
                title={
                    editingChannel === null
                        ? 'Tambah aturan kanal Midtrans'
                        : 'Ubah aturan kanal Midtrans'
                }
                onSubmit={submitChannel}
                processing={channelForm.processing}
                submitLabel="Simpan aturan"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="ch-unit">Unit</Label>
                    <Select
                        value={channelForm.data.unit_id}
                        onValueChange={(v) =>
                            channelForm.setData((prev) => ({
                                ...prev,
                                unit_id: v,
                                cash_box_id: firstBoxForUnit(v),
                            }))
                        }
                        disabled={unitScoped || editingChannel !== null}
                    >
                        <SelectTrigger id="ch-unit">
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
                    {channelForm.errors.unit_id && (
                        <p className="text-xs text-destructive">
                            {channelForm.errors.unit_id}
                        </p>
                    )}
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="ch-channel">Kanal Midtrans</Label>
                    <Select
                        value={channelForm.data.channel}
                        onValueChange={(v) => channelForm.setData('channel', v)}
                        disabled={editingChannel !== null}
                    >
                        <SelectTrigger id="ch-channel">
                            <SelectValue placeholder="Pilih kanal" />
                        </SelectTrigger>
                        <SelectContent>
                            {availableChannelOptions.map((c) => (
                                <SelectItem key={c.value} value={c.value}>
                                    {c.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {channelForm.errors.channel && (
                        <p className="text-xs text-destructive">
                            {channelForm.errors.channel}
                        </p>
                    )}
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="ch-box">Rekening tujuan</Label>
                    <Select
                        value={channelForm.data.cash_box_id}
                        onValueChange={(v) =>
                            channelForm.setData('cash_box_id', v)
                        }
                    >
                        <SelectTrigger id="ch-box">
                            <SelectValue placeholder="Pilih rekening aktif" />
                        </SelectTrigger>
                        <SelectContent>
                            {selectedUnitBoxes.map((b) => (
                                <SelectItem key={b.id} value={String(b.id)}>
                                    {b.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {channelForm.errors.cash_box_id && (
                        <p className="text-xs text-destructive">
                            {channelForm.errors.cash_box_id}
                        </p>
                    )}
                </div>
            </FormDialog>
        </StaffLayout>
    );
}
