import { Head, router, useForm } from '@inertiajs/react';
import {
    ArrowRightLeft,
    BookOpenCheck,
    MoveRight,
    Pencil,
    Plus,
    Trash2,
    Undo2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import JournalController from '@/actions/App/Http/Controllers/Admin/Accounting/JournalController';
import { LedgerFilter } from '@/components/accounting/ledger-filter';
import { DateInput } from '@/components/app/date-input';
import { EmptyState } from '@/components/app/empty-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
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
import StaffLayout from '@/layouts/staff-layout';
import { formatRupiah } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type Option = { value: string; label: string };
type JournalLine = {
    account: string;
    debit: number;
    credit: number;
    memo: string | null;
};
type Row = {
    uid: string;
    id: number;
    origin: 'manual' | 'cash_entry';
    number: string;
    date: string;
    description: string;
    source: string;
    source_label: string;
    total: number;
    is_reversal: boolean;
    reversed: boolean;
    reversal_reason: string | null;
    can_reverse: boolean;
    can_reclassify?: boolean;
    edit_lines?: {
        ledger_account_id: string;
        debit: number;
        credit: number;
        memo: string | null;
    }[];
    lines: JournalLine[];
};
type Props = {
    rows: PaginatedResource<Row>;
    filters: {
        unit: number;
        from: string | null;
        to: string | null;
        source: string | null;
        account: number | null;
        search: string;
    };
    unitScoped: boolean;
    unitOptions: Option[];
    sourceOptions: Option[];
    accountOptions: Option[];
};
type FormLine = {
    ledger_account_id: string;
    debit: string;
    credit: string;
    memo: string;
};

const blank = (): FormLine => ({
    ledger_account_id: '',
    debit: '',
    credit: '',
    memo: '',
});
const toInt = (v: string) => Number(v.replace(/\D/g, '')) || 0;
const formatDate = (iso: string) => iso.split('-').reverse().join('/');

export default function Journals({
    rows,
    filters,
    unitScoped,
    unitOptions,
    sourceOptions,
    accountOptions,
}: Props) {
    const [range, setRange] = useState({
        from: filters.from ?? '',
        to: filters.to ?? '',
    });
    const [source, setSource] = useState(filters.source ?? '');
    const [account, setAccount] = useState(
        filters.account !== null ? String(filters.account) : '',
    );
    const [search, setSearch] = useState(filters.search);
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Row | null>(null);
    const [reclass, setReclass] = useState<Row | null>(null);
    const [reversing, setReversing] = useState<Row | null>(null);
    const [reason, setReason] = useState('');
    const [moving, setMoving] = useState<Row | null>(null);
    const [moveUnit, setMoveUnit] = useState('');
    const [moveErrors, setMoveErrors] = useState<Record<string, string>>({});

    const form = useForm<{
        unit_id: string;
        entry_date: string;
        description: string;
        reason: string;
        lines: FormLine[];
    }>({
        unit_id: String(filters.unit),
        entry_date: '',
        description: '',
        reason: '',
        lines: [blank(), blank()],
    });

    const debit = form.data.lines.reduce((s, l) => s + toInt(l.debit), 0);
    const credit = form.data.lines.reduce((s, l) => s + toInt(l.credit), 0);
    const balanced = debit === credit && debit > 0;

    const setLine = (i: number, changes: Partial<FormLine>) =>
        form.setData(
            'lines',
            form.data.lines.map((l, idx) =>
                idx === i ? { ...l, ...changes } : l,
            ),
        );

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            unit_id: String(filters.unit),
            lines: d.lines.map((l) => ({
                ledger_account_id: l.ledger_account_id,
                debit: toInt(l.debit),
                credit: toInt(l.credit),
                memo: l.memo,
            })),
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                setEditing(null);
                form.reset();
            },
        };
        if (editing) {
            form.put(JournalController.update.url(editing.id), options);
        } else {
            form.post(JournalController.store.url(), options);
        }
    };

    const startReclass = (j: Row) => {
        const base = j.edit_lines ?? [];
        form.clearErrors();
        form.setData({
            unit_id: String(filters.unit),
            entry_date: new Date().toLocaleDateString('en-CA', {
                timeZone: 'Asia/Makassar',
            }),
            description: `Reklasifikasi ${j.number}: ${j.description}`.slice(
                0,
                255,
            ),
            reason: '',
            lines: [
                ...base.map((l) => ({
                    ledger_account_id: l.ledger_account_id,
                    debit: l.credit > 0 ? String(l.credit) : '',
                    credit: l.debit > 0 ? String(l.debit) : '',
                    memo: `Membalik ${j.number}`,
                })),
                ...base.map((l) => ({
                    ledger_account_id: l.ledger_account_id,
                    debit: l.debit > 0 ? String(l.debit) : '',
                    credit: l.credit > 0 ? String(l.credit) : '',
                    memo: `Pencatatan ulang ${j.number}`,
                })),
            ],
        });
        setEditing(null);
        setReclass(j);
        setOpen(true);
    };

    const startEdit = (j: Row) => {
        form.clearErrors();
        form.setData({
            unit_id: String(filters.unit),
            entry_date: j.date,
            description: j.description,
            reason: '',
            lines: (j.edit_lines ?? []).map((l) => ({
                ledger_account_id: l.ledger_account_id,
                debit: l.debit > 0 ? String(l.debit) : '',
                credit: l.credit > 0 ? String(l.credit) : '',
                memo: l.memo ?? '',
            })),
        });
        setReclass(null);
        setEditing(j);
        setOpen(true);
    };

    const errorOf = (key: string) =>
        (form.errors as Record<string, string | undefined>)[key];

    const url = JournalController.index.url();
    const apply = (changes: { from?: string; to?: string }) =>
        setRange((r) => ({ ...r, ...changes }));

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                { title: 'Jurnal Pembukuan', href: url },
            ]}
        >
            <Head title="Jurnal Pembukuan" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={BookOpenCheck}
                    accent="blue"
                    title="Jurnal Pembukuan"
                    description="Seluruh jurnal berpasangan (otomatis dari Buku Kas Umum dan jurnal manual). Total debit selalu sama dengan total kredit."
                    actions={
                        <>
                            <ExportButtons current />
                            <Button
                                type="button"
                                onClick={() => {
                                    form.reset();
                                    form.clearErrors();
                                    setEditing(null);
                                    setReclass(null);
                                    setOpen(true);
                                }}
                            >
                                <Plus aria-hidden /> Jurnal baru
                            </Button>
                        </>
                    }
                />

                <LedgerFilter
                    url={url}
                    unit={filters.unit}
                    unitOptions={
                        unitScoped ? unitOptions.slice(0, 1) : unitOptions
                    }
                    extra={{
                        source: source || null,
                        account: account || null,
                        search: search || null,
                    }}
                    from={range.from}
                    to={range.to}
                    onChange={apply}
                >
                    <Select
                        value={source || 'all'}
                        onValueChange={(v) => setSource(v === 'all' ? '' : v)}
                    >
                        <SelectTrigger
                            className="w-full @lg:w-48"
                            aria-label="Sumber"
                        >
                            <SelectValue placeholder="Semua sumber" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua sumber</SelectItem>
                            {sourceOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={account || 'all'}
                        onValueChange={(v) => setAccount(v === 'all' ? '' : v)}
                    >
                        <SelectTrigger
                            className="w-full @lg:w-56"
                            aria-label="Akun"
                        >
                            <SelectValue placeholder="Semua akun" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua akun</SelectItem>
                            {accountOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari no. bukti atau keterangan"
                        aria-label="Cari jurnal"
                        className="w-full @lg:w-56"
                    />
                </LedgerFilter>

                {rows.data.length === 0 ? (
                    <EmptyState
                        title="Belum ada jurnal"
                        description="Belum ada transaksi Buku Kas atau jurnal manual yang cocok dengan filter."
                    />
                ) : (
                    <div className="space-y-3">
                        {rows.data.map((j) => (
                            <section
                                key={j.uid}
                                className="overflow-hidden rounded-xl border border-border bg-card shadow-xs"
                            >
                                <header className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-2.5">
                                    <div>
                                        <p className="flex flex-wrap items-center gap-2 text-sm font-semibold">
                                            <span>{j.number}</span>
                                            <span className="font-normal text-muted-foreground">
                                                {formatDate(j.date)}
                                            </span>
                                            <StatusBadge variant="muted">
                                                {j.source_label}
                                            </StatusBadge>
                                            {j.is_reversal && (
                                                <StatusBadge variant="muted">
                                                    Pembalik
                                                </StatusBadge>
                                            )}
                                            {j.reversed && (
                                                <StatusBadge variant="attention">
                                                    Sudah dikoreksi
                                                </StatusBadge>
                                            )}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {j.description}
                                        </p>
                                    </div>
                                    {j.can_reclassify && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => startReclass(j)}
                                        >
                                            <ArrowRightLeft aria-hidden />{' '}
                                            Reklasifikasi
                                        </Button>
                                    )}
                                    {j.can_reverse && (
                                        <div className="flex gap-2">
                                            {j.origin === 'manual' && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => startEdit(j)}
                                                >
                                                    <Pencil aria-hidden /> Edit
                                                </Button>
                                            )}
                                            {j.origin === 'manual' &&
                                                !unitScoped && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => {
                                                            setReason('');
                                                            setMoveUnit('');
                                                            setMoveErrors({});
                                                            setMoving(j);
                                                        }}
                                                    >
                                                        <MoveRight
                                                            aria-hidden
                                                        />{' '}
                                                        Pindah unit
                                                    </Button>
                                                )}
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setReason('');
                                                    setReversing(j);
                                                }}
                                            >
                                                <Undo2 aria-hidden /> Koreksi
                                            </Button>
                                        </div>
                                    )}
                                </header>
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="text-xs text-muted-foreground">
                                            <th className="px-4 py-1.5 text-left font-medium">
                                                Akun
                                            </th>
                                            <th className="px-4 py-1.5 text-right font-medium">
                                                Debit
                                            </th>
                                            <th className="px-4 py-1.5 text-right font-medium">
                                                Kredit
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {j.lines.map((l, i) => (
                                            <tr key={i}>
                                                <td className="px-4 py-1.5">
                                                    {l.account}
                                                    {l.memo && (
                                                        <span className="ml-2 text-xs text-muted-foreground">
                                                            {l.memo}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-1.5 text-right">
                                                    {l.debit > 0 && (
                                                        <MoneyText
                                                            amount={l.debit}
                                                        />
                                                    )}
                                                </td>
                                                <td className="px-4 py-1.5 text-right">
                                                    {l.credit > 0 && (
                                                        <MoneyText
                                                            amount={l.credit}
                                                        />
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                        ))}
                        <div className="flex items-center justify-between text-sm text-muted-foreground">
                            <span>
                                {rows.meta.from}–{rows.meta.to} dari{' '}
                                {rows.meta.total} jurnal
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={rows.meta.current_page <= 1}
                                    onClick={() =>
                                        router.get(
                                            url,
                                            {
                                                ...filters,
                                                page:
                                                    rows.meta.current_page - 1,
                                            },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Sebelumnya
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        rows.meta.current_page >=
                                        rows.meta.last_page
                                    }
                                    onClick={() =>
                                        router.get(
                                            url,
                                            {
                                                ...filters,
                                                page:
                                                    rows.meta.current_page + 1,
                                            },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Berikutnya
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            <FormDialog
                open={open}
                onOpenChange={(o) => {
                    setOpen(o);
                    if (!o) {
                        setEditing(null);
                        setReclass(null);
                        form.reset();
                        form.clearErrors();
                    }
                }}
                title={
                    editing
                        ? `Edit jurnal ${editing.number}`
                        : reclass
                          ? `Reklasifikasi ${reclass.number}`
                          : 'Jurnal baru'
                }
                description={
                    editing
                        ? 'Jurnal lama dibalik otomatis, lalu jurnal baru ini dicatat. Riwayat tetap tersimpan.'
                        : reclass
                          ? 'Dua baris pertama membalik pencatatan asal, dua baris berikutnya adalah pencatatan yang benar: ganti akun atau nominalnya di sana. Transaksi aslinya (tagihan, dompet) tidak berubah.'
                          : 'Minimal dua baris. Isi debit atau kredit pada setiap baris.'
                }
                onSubmit={submit}
                processing={form.processing}
                contentClassName="sm:max-w-3xl"
            >
                <div className="grid gap-3 @lg:grid-cols-[10rem_1fr]">
                    <div className="space-y-1.5">
                        <Label htmlFor="entry_date">Tanggal</Label>
                        <DateInput
                            id="entry_date"
                            value={form.data.entry_date}
                            onChange={(e) =>
                                form.setData('entry_date', e.target.value)
                            }
                        />
                        <InputError message={form.errors.entry_date} />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="description">Keterangan</Label>
                        <Input
                            id="description"
                            value={form.data.description}
                            placeholder="Mis. Saldo awal kas dan bank"
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                        <InputError message={form.errors.description} />
                    </div>
                </div>

                <div className="space-y-2">
                    {form.data.lines.map((l, i) => (
                        <div
                            key={i}
                            className="grid gap-2 rounded-lg border border-border p-2 @lg:grid-cols-[1fr_8rem_8rem_2.5rem]"
                        >
                            <div className="space-y-1">
                                <Select
                                    value={l.ledger_account_id}
                                    onValueChange={(v) =>
                                        setLine(i, { ledger_account_id: v })
                                    }
                                >
                                    <SelectTrigger
                                        aria-label={`Akun baris ${i + 1}`}
                                    >
                                        <SelectValue placeholder="Pilih akun" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {accountOptions.map((o) => (
                                            <SelectItem
                                                key={o.value}
                                                value={o.value}
                                            >
                                                {o.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errorOf(
                                        `lines.${i}.ledger_account_id`,
                                    )}
                                />
                            </div>
                            <div className="space-y-1">
                                <Input
                                    inputMode="numeric"
                                    aria-label={`Debit baris ${i + 1}`}
                                    placeholder="Debit"
                                    className="text-right tabular-nums"
                                    value={l.debit}
                                    onChange={(e) =>
                                        setLine(i, {
                                            debit: e.target.value,
                                            credit: '',
                                        })
                                    }
                                />
                                <InputError
                                    message={errorOf(`lines.${i}.debit`)}
                                />
                            </div>
                            <div className="space-y-1">
                                <Input
                                    inputMode="numeric"
                                    aria-label={`Kredit baris ${i + 1}`}
                                    placeholder="Kredit"
                                    className="text-right tabular-nums"
                                    value={l.credit}
                                    onChange={(e) =>
                                        setLine(i, {
                                            credit: e.target.value,
                                            debit: '',
                                        })
                                    }
                                />
                                <InputError
                                    message={errorOf(`lines.${i}.credit`)}
                                />
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={`Hapus baris ${i + 1}`}
                                disabled={form.data.lines.length <= 2}
                                onClick={() =>
                                    form.setData(
                                        'lines',
                                        form.data.lines.filter(
                                            (_, idx) => idx !== i,
                                        ),
                                    )
                                }
                            >
                                <Trash2 aria-hidden />
                            </Button>
                        </div>
                    ))}
                    <InputError message={form.errors.lines} />
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            form.setData('lines', [...form.data.lines, blank()])
                        }
                    >
                        <Plus aria-hidden /> Tambah baris
                    </Button>
                </div>

                <p
                    className={
                        balanced
                            ? 'text-sm text-muted-foreground'
                            : 'text-sm text-destructive'
                    }
                >
                    Debit {formatRupiah(debit)} · Kredit {formatRupiah(credit)}
                    {balanced
                        ? ' · seimbang'
                        : ` · selisih ${formatRupiah(Math.abs(debit - credit))}`}
                </p>

                {editing && (
                    <div className="space-y-1.5">
                        <Label htmlFor="edit_reason">Alasan perubahan</Label>
                        <Input
                            id="edit_reason"
                            value={form.data.reason}
                            placeholder="Mis. Salah pilih akun"
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                        />
                        <InputError message={form.errors.reason} />
                    </div>
                )}
            </FormDialog>

            <FormDialog
                open={reversing !== null}
                onOpenChange={(o) => !o && setReversing(null)}
                title="Koreksi jurnal"
                description={`Jurnal ${reversing?.number ?? ''} akan dibalik dengan jurnal pembalik. Jurnal asli tetap tersimpan.`}
                submitLabel="Koreksi"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!reversing) {
                        return;
                    }
                    router.post(
                        JournalController.reverse.url(reversing.id),
                        { reason },
                        {
                            preserveScroll: true,
                            onSuccess: () => setReversing(null),
                        },
                    );
                }}
            >
                <div className="space-y-1.5">
                    <Label htmlFor="reason">Alasan koreksi</Label>
                    <Input
                        id="reason"
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                    />
                </div>
            </FormDialog>
            <FormDialog
                open={moving !== null}
                onOpenChange={(o) => !o && setMoving(null)}
                title="Pindah unit jurnal"
                description={`Jurnal ${moving?.number ?? ''} dibalik di unit ini, lalu dicatat ulang di unit tujuan dengan tanggal dan nominal yang sama. Akun dipadankan otomatis.`}
                submitLabel="Pindahkan"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!moving) {
                        return;
                    }
                    router.post(
                        JournalController.moveUnit.url(moving.id),
                        { unit_id: moveUnit, reason },
                        {
                            preserveScroll: true,
                            onError: (errs) => setMoveErrors(errs),
                            onSuccess: () => setMoving(null),
                        },
                    );
                }}
            >
                <div className="space-y-1.5">
                    <Label htmlFor="move-unit">Unit tujuan</Label>
                    <Select value={moveUnit} onValueChange={setMoveUnit}>
                        <SelectTrigger id="move-unit" className="w-full">
                            <SelectValue placeholder="Pilih unit tujuan" />
                        </SelectTrigger>
                        <SelectContent>
                            {unitOptions
                                .filter((o) => o.value !== String(filters.unit))
                                .map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                        </SelectContent>
                    </Select>
                    <InputError message={moveErrors.unit_id} />
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="move-reason">Alasan pemindahan</Label>
                    <Input
                        id="move-reason"
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                    />
                    <InputError message={moveErrors.reason} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}
