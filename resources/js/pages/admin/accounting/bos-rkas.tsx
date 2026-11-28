import { Head, router, useForm } from '@inertiajs/react';
import {
    ClipboardList,
    Hourglass,
    Landmark,
    Pencil,
    PlusCircle,
    Target,
    Trash2,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import BosController from '@/actions/App/Http/Controllers/Admin/Accounting/BosController';
import type { BosScopeProps } from '@/components/accounting/bos-scope';
import {
    BosScope,
    SummaryTile,
    digits,
} from '@/components/accounting/bos-scope';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ExportButtons } from '@/components/app/export-buttons';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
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
import { ChartCard } from '@/components/charts/chart-card';
import { ProgressBars } from '@/components/charts/progress-bars';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';
import { formatRupiah } from '@/lib/format';

type Row = {
    id: number;
    tranche_id: number;
    tranche: string;
    code: string | null;
    name: string;
    notes: string | null;
    budget: number;
    spent: number;
    can_delete: boolean;
};

type Tranche = { id: number; name: string; amount: number; budgeted: number };

type Props = BosScopeProps & {
    rows: Row[];
    tranches: Tranche[];
    trancheId: number | null;
};

const ALL = 'semua';

export default function BosRkas(props: Props) {
    const { rows, tranches, trancheId, filters } = props;
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);
    const form = useForm({
        bos_tranche_id: '',
        code: '',
        name: '',
        budget: '',
        notes: '',
    });

    const scopeQuery = {
        unit: String(filters.unit),
        year: String(filters.year),
    };
    const totalFunds = tranches
        .filter((t) => trancheId === null || t.id === trancheId)
        .reduce((s, t) => s + t.amount, 0);
    const budget = rows.reduce((s, r) => s + r.budget, 0);
    const spent = rows.reduce((s, r) => s + r.spent, 0);

    const selectedTranche = tranches.find(
        (t) => String(t.id) === form.data.bos_tranche_id,
    );
    const room =
        selectedTranche === undefined
            ? null
            : selectedTranche.amount -
              selectedTranche.budgeted +
              (editing !== null && editing !== 'new' ? editing.budget : 0);

    const openForm = (row: Row | 'new') => {
        form.clearErrors();
        form.setData(
            row === 'new'
                ? {
                      bos_tranche_id: String(
                          trancheId ?? tranches[0]?.id ?? '',
                      ),
                      code: '',
                      name: '',
                      budget: '',
                      notes: '',
                  }
                : {
                      bos_tranche_id: String(row.tranche_id),
                      code: row.code ?? '',
                      name: row.name,
                      budget: String(row.budget),
                      notes: row.notes ?? '',
                  },
        );
        setEditing(row);
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        };
        if (editing === 'new') {
            form.post(BosController.storeActivity.url(), opts);
        } else if (editing) {
            form.put(BosController.updateActivity.url(editing.id), opts);
        }
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'name',
            label: 'Kegiatan',
            render: (r) => (
                <div className="max-w-96">
                    <div className="font-medium">
                        {r.code && (
                            <span className="mr-1.5 text-muted-foreground tabular-nums">
                                {r.code}
                            </span>
                        )}
                        {r.name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {r.tranche}
                        {r.notes && ` · ${r.notes}`}
                    </div>
                </div>
            ),
        },
        {
            key: 'budget',
            label: 'Pagu',
            align: 'right',
            render: (r) => <MoneyText amount={r.budget} />,
        },
        {
            key: 'spent',
            label: 'Realisasi',
            align: 'right',
            render: (r) => {
                const pct = r.budget > 0 ? (r.spent / r.budget) * 100 : 0;

                return (
                    <div className="ml-auto w-36 space-y-1">
                        <MoneyText amount={r.spent} />
                        <div
                            className="h-1.5 rounded-full bg-muted"
                            role="img"
                            aria-label={`Serapan ${Math.round(pct)} persen`}
                        >
                            <div
                                className={cn(
                                    'h-full rounded-full',
                                    pct >= 100 ? 'bg-success' : 'bg-primary',
                                )}
                                style={{ width: `${Math.min(100, pct)}%` }}
                            />
                        </div>
                    </div>
                );
            },
        },
        {
            key: 'left',
            label: 'Sisa pagu',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => (
                <MoneyText
                    amount={r.budget - r.spent}
                    className="font-medium"
                />
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-1">
                    <Button
                        size="icon"
                        variant="ghost"
                        aria-label={`Ubah ${r.name}`}
                        onClick={() => openForm(r)}
                    >
                        <Pencil className="size-4" />
                    </Button>
                    {r.can_delete && (
                        <Button
                            size="icon"
                            variant="ghost"
                            aria-label={`Hapus ${r.name}`}
                            onClick={() => setDeleting(r)}
                        >
                            <Trash2 className="size-4 text-destructive" />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    const addButton =
        tranches.length > 0 ? (
            <Button type="button" onClick={() => openForm('new')}>
                <PlusCircle className="size-4" strokeWidth={1.75} />
                Tambah kegiatan
            </Button>
        ) : undefined;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                { title: 'RKAS BOS', href: BosController.rkas.url() },
            ]}
        >
            <Head title="RKAS BOS" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={ClipboardList}
                    accent="blue"
                    title="RKAS BOS"
                    description="Rencana kegiatan dan pagu anggaran per termin. Total pagu tidak boleh melebihi dana termin, dan belanja di BKU BOS tidak boleh melebihi pagu kegiatannya."
                    actions={
                        <>
                            <ExportButtons
                                pdfHref={`${BosController.rkasPdf.url()}?${new URLSearchParams(scopeQuery).toString()}`}
                            />
                            {addButton}
                        </>
                    }
                />

                <BosScope
                    url={BosController.rkas.url()}
                    scope={props}
                    extra={trancheId ? { tranche: String(trancheId) } : {}}
                />

                {tranches.length > 1 && (
                    <Select
                        value={trancheId === null ? ALL : String(trancheId)}
                        onValueChange={(v) =>
                            router.get(
                                BosController.rkas.url(),
                                {
                                    ...scopeQuery,
                                    ...(v === ALL ? {} : { tranche: v }),
                                },
                                { preserveScroll: true, replace: true },
                            )
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-56"
                            aria-label="Saring termin"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua termin</SelectItem>
                            {tranches.map((t) => (
                                <SelectItem key={t.id} value={String(t.id)}>
                                    {t.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}

                <section
                    aria-label="Ringkasan anggaran"
                    className="grid grid-cols-2 gap-3 @3xl:grid-cols-4"
                >
                    <SummaryTile
                        icon={Landmark}
                        accent="blue"
                        label="Dana termin"
                        amount={totalFunds}
                    />
                    <SummaryTile
                        icon={Target}
                        accent="violet"
                        label="Total pagu"
                        amount={budget}
                        hint={`Belum dianggarkan ${formatRupiah(totalFunds - budget)}`}
                    />
                    <SummaryTile
                        label="Realisasi"
                        amount={spent}
                        hint={
                            budget > 0
                                ? `Serapan ${Math.round((spent / budget) * 100)}%`
                                : undefined
                        }
                    />
                    <SummaryTile
                        icon={Hourglass}
                        accent="amber"
                        label="Sisa pagu"
                        amount={budget - spent}
                    />
                </section>

                {rows.length > 0 && (
                    <ChartCard
                        title="Serapan per kegiatan"
                        description="Realisasi belanja dibanding pagu"
                    >
                        <ProgressBars
                            accent="violet"
                            items={[...rows]
                                .sort((a, b) => b.budget - a.budget)
                                .map((r) => ({
                                    label: r.name,
                                    sublabel: r.tranche,
                                    value: r.spent,
                                    target: r.budget,
                                }))}
                        />
                    </ChartCard>
                )}

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.id}
                    empty={{
                        title:
                            tranches.length === 0
                                ? 'Belum ada dana BOS'
                                : 'Belum ada kegiatan',
                        description:
                            tranches.length === 0
                                ? `Catat dulu dana BOS masuk untuk tahun anggaran ${filters.year} di menu Dana BOS Masuk.`
                                : 'Tambahkan kegiatan dan pagu anggarannya.',
                        action: addButton,
                    }}
                />
            </div>

            <FormDialog
                open={editing !== null}
                onOpenChange={(o) => !o && setEditing(null)}
                title={
                    editing === 'new'
                        ? 'Tambah kegiatan RKAS'
                        : 'Ubah kegiatan RKAS'
                }
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Simpan kegiatan"
            >
                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="grid gap-2 sm:col-span-3">
                        <Label htmlFor="ra-tranche">Termin</Label>
                        <Select
                            value={form.data.bos_tranche_id || undefined}
                            onValueChange={(v) =>
                                form.setData('bos_tranche_id', v)
                            }
                            disabled={editing !== 'new'}
                        >
                            <SelectTrigger id="ra-tranche">
                                <SelectValue placeholder="Pilih termin" />
                            </SelectTrigger>
                            <SelectContent>
                                {tranches.map((t) => (
                                    <SelectItem key={t.id} value={String(t.id)}>
                                        {t.name} · {formatRupiah(t.amount)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.bos_tranche_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="ra-code">Kode (opsional)</Label>
                        <Input
                            id="ra-code"
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                            maxLength={30}
                        />
                    </div>
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="ra-name">Nama kegiatan</Label>
                        <Input
                            id="ra-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            maxLength={150}
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2 sm:col-span-3">
                        <Label htmlFor="ra-budget">Pagu anggaran (Rp)</Label>
                        <Input
                            id="ra-budget"
                            inputMode="numeric"
                            value={form.data.budget}
                            onChange={(e) =>
                                form.setData('budget', digits(e.target.value))
                            }
                            className="tabular-nums"
                            required
                        />
                        {room !== null && (
                            <p className="text-xs text-muted-foreground">
                                Bisa dianggarkan maksimal {formatRupiah(room)}
                            </p>
                        )}
                        <InputError message={form.errors.budget} />
                    </div>
                    <div className="grid gap-2 sm:col-span-3">
                        <Label htmlFor="ra-notes">Keterangan (opsional)</Label>
                        <Input
                            id="ra-notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={255}
                        />
                    </div>
                </div>
            </FormDialog>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Hapus kegiatan"
                description={`Kegiatan "${deleting?.name ?? ''}" dan pagunya dihapus dari RKAS. Kegiatan yang sudah punya belanja tidak bisa dihapus.`}
                confirmLabel="Hapus kegiatan"
                loading={busy}
                onConfirm={() =>
                    deleting &&
                    router.delete(
                        BosController.destroyActivity.url(deleting.id),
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

BosRkas.layout = (page: ReactNode) => page;
