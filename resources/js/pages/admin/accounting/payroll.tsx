import { Head, router, useForm, Link } from '@inertiajs/react';
import {
    BadgeCheck,
    Ban,
    FilePlus2,
    Info,
    MoreHorizontal,
    Pencil,
    Printer,
    Sparkles,
    Trash2,
    TriangleAlert,
    Users,
    Wallet,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useMemo, useState } from 'react';
import TeachingLoadController from '@/actions/App/Http/Controllers/Admin/TeachingLoadController';
import AllowanceController from '@/actions/App/Http/Controllers/Admin/Accounting/AllowanceController';
import PayrollController from '@/actions/App/Http/Controllers/Admin/Accounting/PayrollController';
import { SummaryTile, digits } from '@/components/accounting/bos-scope';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { ExportButtons } from '@/components/app/export-buttons';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { StatTile } from '@/components/app/stat-tile';
import StaffLayout from '@/layouts/staff-layout';
import { formatRupiah } from '@/lib/format';
import { MonthInput } from '@/components/app/month-input';

type Slip = {
    id: number;
    number: string;
    status: 'draft' | 'paid' | 'cancelled';
    base_salary: number;
    allowance: number;
    allowance_lines: { name: string; amount: number }[];
    teaching_hours: number;
    teaching_hours_source:
        | 'schedule'
        | 'previous'
        | 'manual'
        | 'presence'
        | null;
    hourly_rate: number;
    bonus: number;
    attendance_deduction: number;
    loan_deduction: number;
    other_deduction: number;
    notes: string | null;
    gross: number;
    deductions: number;
    net: number;
    paid_date: string | null;
    cash_box: string | null;
    cancel_reason: string | null;
};
type Row = {
    staff_id: number;
    name: string;
    position: string | null;
    nip: string | null;
    defaults: {
        base_salary: number;
        allowance: number;
        hourly_rate: number;
        teaching_hours: number;
        hours_source: 'schedule' | 'presence' | null;
        allowance_lines: { name: string; amount: number }[];
    } | null;
    slip: Slip | null;
    cancelled: number;
    /** JP/minggu dari jadwal mengajar (semua unit); null = tidak ada di jadwal. */
    schedule_jp: number | null;
    schedule_units: { unit: string; jp: number }[];
    warnings: string[];
};

const HOURS_SOURCE: Record<string, string> = {
    schedule: 'dari jadwal',
    previous: 'salinan bulan lalu',
    manual: 'diisi manual',
    presence: 'dari presensi per JP',
};
type Readiness = {
    key: string;
    level: 'warn' | 'info';
    text: string;
    action: 'prepare' | 'use_schedule' | null;
    href: string | null;
    href_label: string | null;
};
type Option = { value: string; label: string };
type Props = {
    rows: Row[];
    cancelledSlips: (Slip & { name: string })[];
    summary: {
        staff: number;
        draft: number;
        draft_total: number;
        paid: number;
        paid_total: number;
    };
    filters: { unit: number; month: string };
    monthLabel: string;
    unitOptions: Option[];
    honorBasis: 'schedule' | 'presence';
    readiness: Readiness[];
    fundingAccounts: { id: number; name: string; balance: number }[];
    cashBoxOptions: {
        id: number;
        unit_id: number;
        kind: string;
        name: string;
        is_default: boolean;
    }[];
    today: string;
};

const FIELDS = [
    ['base_salary', 'Gaji pokok'],
    ['allowance', 'Tunjangan'],
    ['teaching_hours', 'Jumlah JP'],
    ['hourly_rate', 'Tarif per JP (Rp)'],
    ['bonus', 'Bonus / insentif'],
    ['attendance_deduction', 'Potongan absensi'],
    ['loan_deduction', 'Potongan kasbon'],
    ['other_deduction', 'Potongan lain'],
] as const;

type FieldKey = (typeof FIELDS)[number][0];

export default function Payroll(props: Props) {
    const {
        rows,
        cancelledSlips,
        summary,
        filters,
        monthLabel,
        unitOptions,
        honorBasis,
        readiness,
        fundingAccounts,
        cashBoxOptions,
        today,
    } = props;
    const [editing, setEditing] = useState<Row | null>(null);
    const [selected, setSelected] = useState<number[]>([]);
    const [paying, setPaying] = useState(false);
    const defaultCashBoxId = String(
        (
            cashBoxOptions.find((b) => b.is_default && b.kind === 'bank') ??
            cashBoxOptions[0]
        )?.id ?? '',
    );
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const [deleting, setDeleting] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);

    const blankSlip = Object.fromEntries(
        FIELDS.map(([k]) => [k, '0']),
    ) as Record<FieldKey, string>;
    const form = useForm({
        staff_profile_id: '',
        month: filters.month,
        notes: '',
        ...blankSlip,
    });
    const payForm = useForm({
        slip_ids: [] as number[],
        funding_account_id: '',
        cash_box_id: defaultCashBoxId,
        paid_date: today,
    });
    const cancelForm = useForm({ reason: '' });

    const drafts = rows.filter((r) => r.slip?.status === 'draft');
    const selectedTotal = drafts
        .filter((r) => selected.includes(r.slip!.id))
        .reduce((s, r) => s + r.slip!.net, 0);
    const query = new URLSearchParams({
        unit: String(filters.unit),
        month: filters.month,
    }).toString();

    const num = (k: FieldKey) => Number(form.data[k] || 0);
    const preview = useMemo(() => {
        const gross =
            num('base_salary') +
            num('allowance') +
            num('teaching_hours') * num('hourly_rate') +
            num('bonus');
        const ded =
            num('attendance_deduction') +
            num('loan_deduction') +
            num('other_deduction');

        return { gross, ded, net: gross - ded };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data]);

    const visit = (changes: Record<string, string>) =>
        router.get(
            PayrollController.index.url(),
            { unit: String(filters.unit), month: filters.month, ...changes },
            {
                preserveScroll: true,
                replace: true,
                onSuccess: () => setSelected([]),
            },
        );

    const post = (url: string, data: Record<string, string | number> = {}) =>
        router.post(url, data, { preserveScroll: true });
    const scope = { unit_id: filters.unit, month: filters.month };
    const prepare = () => post(PayrollController.prepare.url(), scope);
    const setBasis = (basis: 'schedule' | 'presence') =>
        post(PayrollController.setHonorBasis.url(), { basis });

    const openEdit = (r: Row) => {
        form.clearErrors();
        const src = r.slip ?? {
            ...r.defaults,
            bonus: 0,
            attendance_deduction: 0,
            loan_deduction: 0,
            other_deduction: 0,
            notes: null,
        };
        form.setData({
            staff_profile_id: String(r.staff_id),
            month: filters.month,
            notes: src.notes ?? '',
            ...(Object.fromEntries(
                FIELDS.map(([k]) => [
                    k,
                    String(Number((src as Record<string, unknown>)[k] ?? 0)),
                ]),
            ) as Record<FieldKey, string>),
        });
        setEditing(r);
    };
    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        };
        if (editing?.slip) {
            form.put(PayrollController.update.url(editing.slip.id), opts);
        } else {
            form.post(PayrollController.store.url(), opts);
        }
    };
    const submitPay = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        payForm.transform((d) => ({ ...d, slip_ids: selected }));
        payForm.post(PayrollController.pay.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setPaying(false);
                setSelected([]);
            },
        });
    };
    const submitCancel = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (cancelling?.slip) {
            cancelForm.post(PayrollController.cancel.url(cancelling.slip.id), {
                preserveScroll: true,
                onSuccess: () => setCancelling(null),
            });
        }
    };

    const toggle = (id: number, on: boolean) =>
        setSelected((s) => (on ? [...s, id] : s.filter((x) => x !== id)));

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'pick',
            label: '',
            render: (r) =>
                r.slip?.status === 'draft' ? (
                    <Checkbox
                        checked={selected.includes(r.slip.id)}
                        onCheckedChange={(v) => toggle(r.slip!.id, v === true)}
                        aria-label={`Pilih ${r.name}`}
                    />
                ) : null,
        },
        {
            key: 'name',
            label: 'Pegawai',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.name}</div>
                    <div className="text-xs text-muted-foreground">
                        {[r.position, r.nip && `NIP ${r.nip}`]
                            .filter(Boolean)
                            .join(' · ') || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'jp',
            label: honorBasis === 'presence' ? 'JP bulan ini' : 'JP/minggu',
            render: (r) => {
                const jp = r.slip ? r.slip.teaching_hours : r.schedule_jp;
                const source = r.slip?.teaching_hours_source
                    ? HOURS_SOURCE[r.slip.teaching_hours_source]
                    : r.slip === null && r.schedule_jp !== null
                      ? 'jadwal'
                      : null;
                const units =
                    r.schedule_units.length > 1
                        ? r.schedule_units
                              .map((u) => `${u.unit} ${u.jp}`)
                              .join(' + ')
                        : null;

                return (
                    <div className="space-y-0.5">
                        <div className="font-medium tabular-nums">
                            {jp === null || (jp === 0 && source === null)
                                ? '—'
                                : jp}
                        </div>
                        {(source || units) && (
                            <div className="text-xs text-muted-foreground">
                                {[source, units].filter(Boolean).join(' · ')}
                            </div>
                        )}
                        {r.warnings.map((w) => (
                            <div
                                key={w}
                                className="flex items-start justify-center gap-1 text-xs font-medium text-warning-foreground"
                            >
                                <TriangleAlert
                                    className="mt-0.5 size-3.5 shrink-0 text-warning"
                                    aria-hidden="true"
                                />
                                <span>{w}</span>
                            </div>
                        ))}
                    </div>
                );
            },
        },
        {
            key: 'gross',
            label: 'Pendapatan',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) =>
                r.slip ? <MoneyText amount={r.slip.gross} /> : null,
        },
        {
            key: 'ded',
            label: 'Potongan',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) =>
                r.slip ? <MoneyText amount={r.slip.deductions} /> : null,
        },
        {
            key: 'net',
            label: 'Gaji bersih',
            align: 'right',
            render: (r) =>
                r.slip ? (
                    <MoneyText amount={r.slip.net} className="font-semibold" />
                ) : (
                    <span className="text-sm text-muted-foreground">
                        Belum ada slip
                    </span>
                ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) =>
                r.slip === null ? null : r.slip.status === 'paid' ? (
                    <StatusBadge variant="success">Dibayar</StatusBadge>
                ) : (
                    <StatusBadge variant="warning">Draf</StatusBadge>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-1">
                    {(r.slip === null || r.slip.status === 'draft') &&
                        (r.slip !== null || r.defaults !== null) && (
                            <Button
                                size="icon"
                                variant="ghost"
                                aria-label={
                                    r.slip
                                        ? `Ubah slip ${r.name}`
                                        : `Buat slip ${r.name}`
                                }
                                onClick={() => openEdit(r)}
                            >
                                {r.slip ? (
                                    <Pencil className="size-4" />
                                ) : (
                                    <FilePlus2 className="size-4" />
                                )}
                            </Button>
                        )}
                    {r.slip && (
                        <Button
                            size="icon"
                            variant="ghost"
                            asChild
                            aria-label={`Cetak slip ${r.name}`}
                        >
                            <a
                                href={PayrollController.slipPdf.url(r.slip.id)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                            </a>
                        </Button>
                    )}
                    {r.slip?.status === 'draft' && (
                        <Button
                            size="icon"
                            variant="ghost"
                            aria-label={`Hapus draf ${r.name}`}
                            onClick={() => setDeleting(r)}
                        >
                            <Trash2 className="size-4 text-destructive" />
                        </Button>
                    )}
                    {r.slip?.status === 'paid' && (
                        <Button
                            size="icon"
                            variant="ghost"
                            aria-label={`Batalkan slip ${r.name}`}
                            onClick={() => {
                                cancelForm.reset();
                                cancelForm.clearErrors();
                                setCancelling(r);
                            }}
                        >
                            <Ban className="size-4 text-destructive" />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                { title: 'Penggajian', href: PayrollController.index.url() },
            ]}
        >
            <Head title="Penggajian" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={Wallet}
                    accent="blue"
                    title="Penggajian"
                    description="Slip gaji per pegawai per bulan. Buat draf dari data pegawai, sesuaikan honor dan potongan, lalu bayar satuan atau sekaligus. Pembayaran tercatat di Buku Kas Umum."
                    actions={
                        <>
                            <ExportButtons
                                pdfHref={`${PayrollController.exportPdf.url()}?${query}`}
                                excelHref={`${PayrollController.exportExcel.url()}?${query}`}
                            />
                            <Button
                                type="button"
                                disabled={filters.unit === 0}
                                title="Buat draf yang belum ada, perbarui JP, lalu perbarui tunjangan semua draf bulan ini"
                                onClick={prepare}
                            >
                                <Sparkles
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Siapkan gaji bulan ini
                            </Button>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button type="button" variant="outline">
                                        <MoreHorizontal
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Lainnya
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        disabled={filters.unit === 0}
                                        onSelect={() =>
                                            post(
                                                PayrollController.generate.url(),
                                                scope,
                                            )
                                        }
                                    >
                                        Buat draf saja
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        disabled={filters.unit === 0}
                                        onSelect={() =>
                                            post(
                                                PayrollController.refreshHours.url(),
                                                scope,
                                            )
                                        }
                                    >
                                        {honorBasis === 'presence'
                                            ? 'Perbarui JP dari presensi'
                                            : 'Perbarui JP dari jadwal'}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        disabled={filters.unit === 0}
                                        onSelect={() =>
                                            post(
                                                PayrollController.refreshAllowances.url(),
                                                scope,
                                            )
                                        }
                                    >
                                        Perbarui tunjangan dari master
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={TeachingLoadController.index.url()}
                                        >
                                            Lihat beban mengajar
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={AllowanceController.index.url()}
                                        >
                                            Master Tunjangan
                                        </Link>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </>
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={String(filters.unit)}
                        onValueChange={(v) => visit({ unit: v })}
                    >
                        <SelectTrigger
                            className="w-full @lg:w-56"
                            aria-label="Unit"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {unitOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <MonthInput
                        value={filters.month}
                        onChange={(e) =>
                            e.target.value && visit({ month: e.target.value })
                        }
                        className="w-full @lg:w-48"
                        aria-label="Bulan gaji"
                    />
                </div>

                <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                    <Info className="size-4 shrink-0" aria-hidden="true" />
                    <span>
                        Honor JP dihitung dari{' '}
                        <strong className="font-medium text-foreground">
                            {honorBasis === 'presence'
                                ? 'JP yang tercatat mengajar (presensi per JP)'
                                : 'jadwal mengajar (JP per minggu × tarif)'}
                        </strong>
                        .
                    </span>
                    <Button
                        type="button"
                        variant="link"
                        className="h-auto p-0"
                        onClick={() =>
                            setBasis(
                                honorBasis === 'presence'
                                    ? 'schedule'
                                    : 'presence',
                            )
                        }
                    >
                        Ubah ke{' '}
                        {honorBasis === 'presence'
                            ? 'jadwal mengajar'
                            : 'presensi per JP'}
                    </Button>
                </p>

                {readiness.length > 0 && (
                    <section
                        aria-label="Kesiapan gaji"
                        className="space-y-2 rounded-xl border border-border bg-card p-4 shadow-xs"
                    >
                        <h2 className="text-sm font-semibold">
                            Yang perlu dicek sebelum gaji dibayar
                        </h2>
                        <ul className="space-y-2">
                            {readiness.map((item) => (
                                <li
                                    key={item.key}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                                >
                                    {item.level === 'warn' ? (
                                        <TriangleAlert
                                            className="size-4 shrink-0 text-warning"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <Info
                                            className="size-4 shrink-0 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                    )}
                                    <span className="min-w-0 flex-1">
                                        {item.text}
                                    </span>
                                    {item.action === 'prepare' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={prepare}
                                        >
                                            Siapkan gaji
                                        </Button>
                                    )}
                                    {item.action === 'use_schedule' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setBasis('schedule')}
                                        >
                                            Pakai jadwal mengajar
                                        </Button>
                                    )}
                                    {item.href && (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link href={item.href}>
                                                {item.href_label}
                                            </Link>
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section
                    aria-label={`Ringkasan ${monthLabel}`}
                    className="grid grid-cols-2 gap-3 @3xl:grid-cols-4"
                >
                    <StatTile
                        label="Pegawai aktif"
                        value={summary.staff}
                        hint={monthLabel}
                        icon={Users}
                        accent="magenta"
                    />
                    <SummaryTile
                        label={`Draf (${summary.draft} slip)`}
                        amount={summary.draft_total}
                        tone={summary.draft > 0 ? 'text-warning' : undefined}
                    />
                    <SummaryTile
                        icon={BadgeCheck}
                        accent="teal"
                        label={`Dibayar (${summary.paid} slip)`}
                        amount={summary.paid_total}
                        tone="text-success"
                    />
                    <SummaryTile
                        icon={Wallet}
                        accent="blue"
                        label="Total gaji bulan ini"
                        amount={summary.draft_total + summary.paid_total}
                    />
                </section>

                {drafts.length > 0 && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-xs">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={
                                    selected.length === drafts.length &&
                                    drafts.length > 0
                                }
                                onCheckedChange={(v) =>
                                    setSelected(
                                        v === true
                                            ? drafts.map((r) => r.slip!.id)
                                            : [],
                                    )
                                }
                            />
                            Pilih semua draf
                        </label>
                        <span className="text-sm text-muted-foreground">
                            {selected.length} dipilih ·{' '}
                            <MoneyText
                                amount={selectedTotal}
                                className="font-semibold text-foreground"
                            />
                        </span>
                        <Button
                            type="button"
                            className="ml-auto"
                            disabled={selected.length === 0}
                            onClick={() => {
                                payForm.clearErrors();
                                setPaying(true);
                            }}
                        >
                            <Wallet className="size-4" strokeWidth={1.75} />
                            Bayar yang dipilih
                        </Button>
                    </div>
                )}

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => `${r.staff_id}-${r.slip?.id ?? 0}`}
                    empty={{
                        title: 'Belum ada pegawai',
                        description:
                            'Tidak ada pegawai aktif di unit ini. Tambahkan di Pengguna > Guru & Staf.',
                    }}
                />

                {cancelledSlips.length > 0 && (
                    <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                        <h2 className="text-sm font-semibold">
                            Slip dibatalkan bulan ini
                        </h2>
                        <ul className="mt-2 space-y-1 text-sm">
                            {cancelledSlips.map((s) => (
                                <li
                                    key={s.id}
                                    className="flex flex-wrap justify-between gap-2"
                                >
                                    <span>
                                        {s.name} · {s.number}
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {s.cancel_reason}
                                        </span>
                                    </span>
                                    <MoneyText
                                        amount={s.net}
                                        className="text-muted-foreground line-through"
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <FormDialog
                open={editing !== null}
                onOpenChange={(o) => !o && setEditing(null)}
                title={`${editing?.slip ? 'Ubah' : 'Buat'} slip · ${editing?.name ?? ''}`}
                description={`Bulan gaji ${monthLabel}.`}
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Simpan draf"
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    {FIELDS.map(([key, label]) => (
                        <div key={key} className="grid gap-2">
                            <Label htmlFor={`ps-${key}`}>{label}</Label>
                            <Input
                                id={`ps-${key}`}
                                inputMode="numeric"
                                value={form.data[key]}
                                onChange={(e) =>
                                    form.setData(
                                        key,
                                        digits(e.target.value) || '0',
                                    )
                                }
                                className="tabular-nums"
                            />
                            <InputError message={form.errors[key]} />
                            {key === 'teaching_hours' && editing && (
                                <p className="text-xs text-muted-foreground">
                                    {editing.slip
                                        ? editing.slip.teaching_hours_source
                                            ? HOURS_SOURCE[
                                                  editing.slip
                                                      .teaching_hours_source
                                              ]
                                            : null
                                        : editing.defaults?.hours_source
                                          ? HOURS_SOURCE[
                                                editing.defaults.hours_source
                                            ]
                                          : 'belum ada di jadwal atau presensi'}
                                </p>
                            )}
                            {key === 'allowance' &&
                                !editing?.slip &&
                                (editing?.defaults?.allowance_lines.length ??
                                    0) > 0 && (
                                    <ul className="space-y-0.5 text-xs text-muted-foreground">
                                        {editing?.defaults?.allowance_lines.map(
                                            (l, i) => (
                                                <li
                                                    key={`${l.name}-${i}`}
                                                    className="flex justify-between gap-2"
                                                >
                                                    <span>{l.name}</span>
                                                    <span className="tabular-nums">
                                                        {formatRupiah(l.amount)}
                                                    </span>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                )}
                            {key === 'allowance' &&
                                (editing?.slip?.allowance_lines.length ?? 0) >
                                    0 && (
                                    <ul className="space-y-0.5 text-xs text-muted-foreground">
                                        {editing?.slip?.allowance_lines.map(
                                            (l, i) => (
                                                <li
                                                    key={`${l.name}-${i}`}
                                                    className="flex justify-between gap-2"
                                                >
                                                    <span>{l.name}</span>
                                                    <span className="tabular-nums">
                                                        {formatRupiah(l.amount)}
                                                    </span>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                )}
                        </div>
                    ))}
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="ps-notes">Catatan (opsional)</Label>
                        <Input
                            id="ps-notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={255}
                        />
                        <InputError message={form.errors.staff_profile_id} />
                    </div>
                    <dl className="grid grid-cols-3 gap-2 rounded-lg bg-muted/60 p-3 text-sm sm:col-span-2">
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Pendapatan
                            </dt>
                            <dd className="tabular-nums">
                                {formatRupiah(preview.gross)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Potongan
                            </dt>
                            <dd className="tabular-nums">
                                {formatRupiah(preview.ded)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Gaji bersih
                            </dt>
                            <dd className="font-semibold tabular-nums">
                                {formatRupiah(preview.net)}
                            </dd>
                        </div>
                    </dl>
                </div>
            </FormDialog>

            <FormDialog
                open={paying}
                onOpenChange={setPaying}
                title={`Bayar ${selected.length} slip gaji`}
                description={`Total ${formatRupiah(selectedTotal)}. Setiap slip menjadi satu entri keluar di Buku Kas Umum.`}
                onSubmit={submitPay}
                processing={payForm.processing}
                submitLabel="Bayar sekarang"
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="pp-fund">Sumber dana</Label>
                        <Select
                            value={payForm.data.funding_account_id || undefined}
                            onValueChange={(v) =>
                                payForm.setData('funding_account_id', v)
                            }
                        >
                            <SelectTrigger id="pp-fund">
                                <SelectValue placeholder="Pilih sumber dana" />
                            </SelectTrigger>
                            <SelectContent>
                                {fundingAccounts.map((a) => (
                                    <SelectItem key={a.id} value={String(a.id)}>
                                        {a.name} · saldo{' '}
                                        {formatRupiah(a.balance)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={
                                payForm.errors.funding_account_id ??
                                (payForm.errors as Record<string, string>)
                                    .amount ??
                                (payForm.errors as Record<string, string>)
                                    .slip_ids
                            }
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="pp-box">Dibayar dari</Label>
                        <Select
                            value={payForm.data.cash_box_id || undefined}
                            onValueChange={(v) =>
                                payForm.setData('cash_box_id', v)
                            }
                        >
                            <SelectTrigger id="pp-box">
                                <SelectValue placeholder="Pilih rekening" />
                            </SelectTrigger>
                            <SelectContent>
                                {cashBoxOptions.map((o) => (
                                    <SelectItem key={o.id} value={String(o.id)}>
                                        {o.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={payForm.errors.cash_box_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="pp-date">Tanggal bayar</Label>
                        <DateInput
                            id="pp-date"
                            value={payForm.data.paid_date}
                            onChange={(e) =>
                                payForm.setData('paid_date', e.target.value)
                            }
                            required
                        />
                        <InputError message={payForm.errors.paid_date} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={cancelling !== null}
                onOpenChange={(o) => !o && setCancelling(null)}
                title={`Batalkan slip ${cancelling?.name ?? ''}`}
                description="Dibuat entri pembalik bertanggal hari ini di Buku Kas Umum. Setelah itu draf baru bisa dibuat untuk bulan yang sama."
                onSubmit={submitCancel}
                processing={cancelForm.processing}
                submitLabel="Batalkan slip"
            >
                <div className="grid gap-2">
                    <Label htmlFor="pc-reason">Alasan pembatalan</Label>
                    <Input
                        id="pc-reason"
                        value={cancelForm.data.reason}
                        onChange={(e) =>
                            cancelForm.setData('reason', e.target.value)
                        }
                        required
                    />
                    <InputError message={cancelForm.errors.reason} />
                </div>
            </FormDialog>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Hapus draf slip"
                description={`Draf slip ${deleting?.name ?? ''} bulan ${monthLabel} dihapus.`}
                confirmLabel="Hapus draf"
                loading={busy}
                onConfirm={() =>
                    deleting?.slip &&
                    router.delete(
                        PayrollController.destroy.url(deleting.slip.id),
                        {
                            preserveScroll: true,
                            onStart: () => setBusy(true),
                            onFinish: () => {
                                setBusy(false);
                                setDeleting(null);
                            },
                        },
                    )
                }
            />
        </StaffLayout>
    );
}

Payroll.layout = (page: ReactNode) => page;
