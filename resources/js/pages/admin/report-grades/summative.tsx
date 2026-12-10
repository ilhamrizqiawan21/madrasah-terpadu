import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ClipboardCheck,
    FileSpreadsheet,
    Lock,
    Plus,
    Trash2,
    Upload,
} from 'lucide-react';
import type { FormEvent, KeyboardEvent, ReactNode } from 'react';
import { useMemo, useState } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import type { AssignmentHeaderProps } from '@/components/report/report-shared';
import {
    AssignmentHeader,
    ExcelImportDialog,
    IntervalLegend,
    achievementOf,
    achievementVariant,
    displayScore,
} from '@/components/report/report-shared';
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
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Scope = {
    id: number;
    sequence: number;
    summary: string;
    kktp: number;
    include_in_mid: boolean;
    learning_objective_id: number | null;
    source_assignment: { id: number; title: string } | null;
    counted: boolean;
};

type Row = {
    student_id: number;
    nisn: string | null;
    nis: string;
    name: string;
    gender: string | null;
    scores: Record<string, string | null>;
    average: string | null;
};

type Props = AssignmentHeaderProps & {
    scopes: Scope[];
    students: Row[];
    defaultKktp: number;
    objectives: { id: number; label: string; description: string }[];
    lockedScopeIds: number[];
};

const NO_OBJECTIVE = 'none';

type ScopeForm = {
    summary: string;
    kktp: number;
    include_in_mid: boolean;
    learning_objective_id: string;
    scores: Record<number, string>;
};

function moveFocus(event: KeyboardEvent<HTMLInputElement>): void {
    if (
        event.key !== 'Enter' &&
        event.key !== 'ArrowDown' &&
        event.key !== 'ArrowUp'
    ) {
        return;
    }

    event.preventDefault();
    const inputs = Array.from(
        document.querySelectorAll<HTMLInputElement>('[data-score-input]'),
    );
    const index = inputs.indexOf(event.currentTarget);
    const next = inputs[index + (event.key === 'ArrowUp' ? -1 : 1)];
    next?.focus();
    next?.select();
}

/**
 * Nilai Sumatif Lingkup Materi (rapor-sts layar 10–11): tabel nilai per LM dan rerata;
 * Tambah membuka modal LM + nilai semua siswa dengan ketercapaian langsung terlihat.
 */
export default function ReportGradeSummative(props: Props) {
    const {
        assignment,
        term,
        scopes,
        students,
        defaultKktp,
        objectives,
        lockedScopeIds,
        can,
    } = props;
    // Kelas yang sudah dikunci wali kelas tidak menerima nilai baru.
    const editable = can.edit && !props.locked;
    const shown = scopes.filter((s) => s.counted);
    const hidden = scopes.length - shown.length;

    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Scope | null>(null);
    const [fillAll, setFillAll] = useState('');
    const [deleting, setDeleting] = useState(false);
    const [busy, setBusy] = useState(false);
    const [importOpen, setImportOpen] = useState(false);
    const form = useForm<ScopeForm>({
        summary: '',
        kktp: defaultKktp,
        include_in_mid: term === 'mid',
        learning_objective_id: NO_OBJECTIVE,
        scores: {},
    });
    const editingSent = editing !== null && lockedScopeIds.includes(editing.id);
    // SUM dari tugas diisi otomatis dari nilai tugas; diubah lewat penilaian tugas.
    const editingFromTask = editing?.source_assignment ?? null;
    const editingLocked = editingSent || editingFromTask !== null;

    const openScope = (scope: Scope | null): void => {
        setEditing(scope);
        setFillAll('');
        form.clearErrors();
        form.setData({
            summary: scope?.summary ?? '',
            kktp: scope?.kktp ?? defaultKktp,
            include_in_mid: scope?.include_in_mid ?? term === 'mid',
            learning_objective_id: scope?.learning_objective_id
                ? String(scope.learning_objective_id)
                : NO_OBJECTIVE,
            scores: Object.fromEntries(
                students.map((s) => [
                    s.student_id,
                    scope ? (s.scores[scope.id] ?? '') : '',
                ]),
            ),
        });
        setOpen(true);
    };

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.transform((data) => ({
            summary: data.summary,
            kktp: data.kktp,
            include_in_mid: data.include_in_mid,
            learning_objective_id:
                data.learning_objective_id === NO_OBJECTIVE
                    ? null
                    : Number(data.learning_objective_id),
            scores: Object.fromEntries(
                Object.entries(data.scores).map(([id, v]) => [
                    id,
                    v.trim() === '' ? null : v.trim().replace(',', '.'),
                ]),
            ),
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        };

        if (editing) {
            form.put(
                ReportGradeController.updateScope.url({
                    assignment: assignment.id,
                    scope: editing.id,
                }),
                options,
            );
        } else {
            form.post(
                ReportGradeController.storeScope.url(assignment.id),
                options,
            );
        }
    };

    const applyFillAll = (): void => {
        if (fillAll.trim() === '') {
            return;
        }

        form.setData(
            'scores',
            Object.fromEntries(
                Object.entries(form.data.scores).map(([id, v]) => [
                    id,
                    v.trim() === '' ? fillAll.trim() : v,
                ]),
            ),
        );
    };

    const destroy = (): void => {
        if (!editing) {
            return;
        }

        router.delete(
            ReportGradeController.destroyScope.url({
                assignment: assignment.id,
                scope: editing.id,
            }),
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setDeleting(false);
                    setOpen(false);
                },
            },
        );
    };

    const filledInEditing = useMemo(
        () =>
            editing === null
                ? 0
                : students.filter(
                      (s) => (s.scores[editing.id] ?? null) !== null,
                  ).length,
        [editing, students],
    );
    const scoreErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('scores'))
        .map(([, message]) => message);

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Penilaian Rapor',
                    href: ReportGradeController.index.url({ query: { term } }),
                },
                {
                    title: `${assignment.subject} · ${assignment.classroom}`,
                    href: ReportGradeController.show.url(assignment.id, {
                        query: { term },
                    }),
                },
                { title: 'Sumatif', href: '#' },
            ]}
        >
            <Head
                title={`Sumatif ${assignment.subject} ${assignment.classroom}`}
            />

            <div className="@container space-y-4">
                <AssignmentHeader
                    props={props}
                    active="summative"
                    title="Nilai Sumatif Lingkup Materi"
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link
                                    href={ReportGradeController.show.url(
                                        assignment.id,
                                        { query: { term } },
                                    )}
                                >
                                    <ArrowLeft
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Kembali
                                </Link>
                            </Button>
                            <Button asChild variant="soft">
                                <a
                                    href={ReportGradeController.exportRdm.url(
                                        assignment.id,
                                        { query: { jenis: 'sumatif' } },
                                    )}
                                >
                                    <FileSpreadsheet
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Export
                                </a>
                            </Button>
                            {editable && (
                                <Button
                                    variant="outline"
                                    onClick={() => setImportOpen(true)}
                                >
                                    <Upload
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Upload
                                </Button>
                            )}
                            {editable && (
                                <Button onClick={() => openScope(null)}>
                                    <Plus
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Tambah
                                </Button>
                            )}
                        </div>
                    }
                />

                {term === 'mid' && hidden > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {hidden} lingkup materi setelah tengah semester tidak
                        ditampilkan di STS. Pilih tab {props.terms[1]?.code}{' '}
                        untuk melihat semua SUM.
                    </p>
                )}

                {students.length === 0 ? (
                    <EmptyState
                        title="Belum ada siswa aktif"
                        description="Siswa muncul setelah dimasukkan ke kelas ini."
                    />
                ) : shown.length === 0 ? (
                    <EmptyState
                        title="Belum ada lingkup materi"
                        description="Klik Tambah untuk membuat TP/lingkup materi pertama sekaligus mengisi nilainya."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full min-w-max border-collapse text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th rowSpan={2} className="w-10 px-2 py-2">
                                        No
                                    </th>
                                    <th rowSpan={2} className="px-3 py-2">
                                        NISN
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className="min-w-48 px-3 py-2"
                                    >
                                        Nama
                                    </th>
                                    <th rowSpan={2} className="w-12 px-2 py-2">
                                        L/P
                                    </th>
                                    <th
                                        colSpan={shown.length}
                                        className="px-2 py-2"
                                    >
                                        Nilai per TP/Lingkup Materi
                                    </th>
                                    <th rowSpan={2} className="px-2 py-2">
                                        Rerata
                                    </th>
                                </tr>
                                <tr className="border-b">
                                    {shown.map((s) => (
                                        <th key={s.id} className="px-1 py-1">
                                            <button
                                                type="button"
                                                disabled={!editable}
                                                onClick={() => openScope(s)}
                                                className="rounded px-2 py-1 font-semibold underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                title={s.summary}
                                            >
                                                SUM {s.sequence}
                                                {s.source_assignment !==
                                                    null && (
                                                    <ClipboardCheck
                                                        className="ml-1 inline size-3"
                                                        aria-label="Dari tugas"
                                                    />
                                                )}
                                                {lockedScopeIds.includes(
                                                    s.id,
                                                ) && (
                                                    <Lock
                                                        className="ml-1 inline size-3"
                                                        aria-label="Terkirim"
                                                    />
                                                )}
                                            </button>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {students.map((r, i) => (
                                    <tr
                                        key={r.student_id}
                                        className="border-b last:border-b-0"
                                    >
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {i + 1}
                                        </td>
                                        <td className="px-3 py-2 tabular-nums">
                                            {r.nisn ?? r.nis}
                                        </td>
                                        <th
                                            scope="row"
                                            className="px-3 py-2 text-left font-medium"
                                        >
                                            {r.name}
                                        </th>
                                        <td className="px-2 py-2 text-center">
                                            {r.gender ?? '–'}
                                        </td>
                                        {shown.map((s) => {
                                            const value =
                                                r.scores[s.id] ?? null;
                                            const below =
                                                value !== null &&
                                                Number(value) < s.kktp;

                                            return (
                                                <td
                                                    key={s.id}
                                                    className={
                                                        below
                                                            ? 'px-2 py-2 text-center font-semibold text-destructive tabular-nums'
                                                            : 'px-2 py-2 text-center tabular-nums'
                                                    }
                                                >
                                                    {displayScore(value)}
                                                </td>
                                            );
                                        })}
                                        <td className="px-2 py-2 text-center font-semibold tabular-nums">
                                            {displayScore(r.average)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {shown.length > 0 && (
                    <div className="rounded-xl border bg-card p-4 text-sm">
                        <h2 className="mb-2 font-semibold">Keterangan SUM</h2>
                        <ul className="space-y-1">
                            {shown.map((s) => (
                                <li key={s.id}>
                                    <b>SUM {s.sequence}</b> = {s.summary}{' '}
                                    <span className="text-muted-foreground tabular-nums">
                                        (KKTP {s.kktp}
                                        {s.include_in_mid
                                            ? ', sampai tengah semester'
                                            : ', setelah tengah semester'}
                                        )
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={
                    editing
                        ? `Ubah Nilai SUM ${editing.sequence}`
                        : 'Tambah Nilai'
                }
                description={`${assignment.subject} · ${assignment.classroom}`}
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Simpan"
                contentClassName="sm:max-w-3xl"
            >
                {editingSent && (
                    <p className="rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-sm">
                        SUM ini sudah ikut terkirim. Minta wali kelas atau
                        operator membatalkan kiriman untuk mengubahnya.
                    </p>
                )}
                {editingFromTask !== null && !editingSent && (
                    <p className="border-info/30 bg-info/10 rounded-lg border px-3 py-2 text-sm">
                        SUM ini berasal dari tugas{' '}
                        <b>{editingFromTask.title}</b>. Nilainya mengikuti
                        penilaian tugas dan tidak diubah di sini.
                    </p>
                )}
                <InputError
                    message={
                        (form.errors as Record<string, string | undefined>)
                            .scope ??
                        (form.errors as Record<string, string | undefined>)
                            .entries
                    }
                />
                <div className="grid gap-3 sm:grid-cols-[6rem_1fr]">
                    <div className="space-y-2">
                        <Label htmlFor="lm-seq">SUM ke</Label>
                        <Input
                            id="lm-seq"
                            readOnly
                            className="text-center tabular-nums"
                            value={
                                editing?.sequence ??
                                (scopes.at(-1)?.sequence ?? 0) + 1
                            }
                        />
                    </div>
                    {objectives.length > 0 && (
                        <div className="space-y-2">
                            <Label htmlFor="lm-tp">
                                Ambil dari Tujuan Pembelajaran (opsional)
                            </Label>
                            <Select
                                value={form.data.learning_objective_id}
                                disabled={editingLocked}
                                onValueChange={(v) => {
                                    const tp = objectives.find(
                                        (o) => String(o.id) === v,
                                    );
                                    form.setData((d) => ({
                                        ...d,
                                        learning_objective_id: v,
                                        summary: tp
                                            ? tp.description
                                            : d.summary,
                                    }));
                                }}
                            >
                                <SelectTrigger id="lm-tp">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NO_OBJECTIVE}>
                                        Tanpa TP
                                    </SelectItem>
                                    {objectives.map((o) => (
                                        <SelectItem
                                            key={o.id}
                                            value={String(o.id)}
                                        >
                                            {o.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                </div>
                <div className="space-y-2">
                    <Label htmlFor="lm-summary">
                        Ringkasan TP/Lingkup Materi
                    </Label>
                    <Textarea
                        id="lm-summary"
                        rows={2}
                        maxLength={500}
                        placeholder="Diawali kata kerja operasional, mis. menjelaskan ketentuan salat fardu"
                        value={form.data.summary}
                        disabled={editingLocked}
                        onChange={(e) =>
                            form.setData('summary', e.target.value)
                        }
                    />
                    <InputError message={form.errors.summary} />
                </div>
                <div className="flex flex-wrap items-end gap-6">
                    <div className="space-y-2">
                        <Label htmlFor="lm-kktp">
                            Nilai Batas Ketercapaian
                        </Label>
                        <Input
                            id="lm-kktp"
                            type="number"
                            min={1}
                            max={100}
                            className="w-24 text-center tabular-nums"
                            value={form.data.kktp}
                            disabled={editingLocked}
                            onChange={(e) =>
                                form.setData('kktp', Number(e.target.value))
                            }
                        />
                        <InputError message={form.errors.kktp} />
                    </div>
                    <div className="flex items-center gap-2 pb-2">
                        <Checkbox
                            id="lm-mid"
                            checked={form.data.include_in_mid}
                            disabled={editingLocked}
                            onCheckedChange={(c) =>
                                form.setData('include_in_mid', c === true)
                            }
                        />
                        <Label htmlFor="lm-mid">
                            Materi sampai tengah semester (dihitung di STS)
                        </Label>
                    </div>
                </div>
                <IntervalLegend kktp={form.data.kktp || defaultKktp} />

                <div className="max-h-[45vh] overflow-y-auto rounded-lg border">
                    <table className="w-full border-collapse text-sm">
                        <thead className="sticky top-0 bg-card">
                            <tr className="border-b">
                                <th className="w-10 px-2 py-2">No</th>
                                <th className="px-3 py-2 text-left">Nama</th>
                                <th className="w-12 px-2 py-2">L/P</th>
                                <th className="w-32 px-2 py-2">
                                    Nilai
                                    {!editingLocked && (
                                        <span className="mt-1 flex gap-1">
                                            <Input
                                                aria-label="Isi semua nilai kosong"
                                                placeholder="Isi semua"
                                                inputMode="decimal"
                                                className="h-7 w-20 text-center text-xs"
                                                value={fillAll}
                                                onChange={(e) =>
                                                    setFillAll(e.target.value)
                                                }
                                                onBlur={applyFillAll}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault();
                                                        applyFillAll();
                                                    }
                                                }}
                                            />
                                        </span>
                                    )}
                                </th>
                                <th className="w-36 px-2 py-2">Ketercapaian</th>
                            </tr>
                        </thead>
                        <tbody>
                            {students.map((s, i) => {
                                const value =
                                    form.data.scores[s.student_id] ?? '';
                                const level = achievementOf(
                                    value,
                                    form.data.kktp || defaultKktp,
                                );

                                return (
                                    <tr
                                        key={s.student_id}
                                        className="border-b last:border-b-0"
                                    >
                                        <td className="px-2 py-1.5 text-center tabular-nums">
                                            {i + 1}
                                        </td>
                                        <td className="px-3 py-1.5 text-left">
                                            {s.name}
                                        </td>
                                        <td className="px-2 py-1.5 text-center">
                                            {s.gender ?? '–'}
                                        </td>
                                        <td className="px-2 py-1.5">
                                            <Input
                                                data-score-input
                                                inputMode="decimal"
                                                aria-label={`Nilai ${s.name}`}
                                                className="h-8 w-20 text-center tabular-nums"
                                                value={value}
                                                disabled={editingLocked}
                                                onKeyDown={moveFocus}
                                                onChange={(e) =>
                                                    form.setData('scores', {
                                                        ...form.data.scores,
                                                        [s.student_id]:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </td>
                                        <td className="px-2 py-1.5 text-center">
                                            {level ? (
                                                <StatusBadge
                                                    variant={
                                                        achievementVariant[
                                                            level.value
                                                        ]
                                                    }
                                                >
                                                    {level.label}
                                                </StatusBadge>
                                            ) : (
                                                '–'
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                {scoreErrors.length > 0 && (
                    <InputError message={scoreErrors[0]} />
                )}
                {editing && editable && !editingSent && (
                    <Button
                        type="button"
                        variant="outline"
                        className="text-destructive"
                        onClick={() => setDeleting(true)}
                    >
                        <Trash2 className="size-4" strokeWidth={1.75} />
                        Hapus SUM {editing.sequence}
                    </Button>
                )}
            </FormDialog>

            <ExcelImportDialog
                open={importOpen}
                onOpenChange={setImportOpen}
                title="Upload nilai sumatif"
                description="Satu sheet per SUM (SUM1, SUM2, …). Sheet SUM baru yang ringkasannya diisi akan dibuat sebagai SUM baru."
                templateUrl={ReportGradeController.summativeTemplate.url(
                    assignment.id,
                )}
                uploadUrl={ReportGradeController.summativeImport.url(
                    assignment.id,
                )}
                term={term}
            />

            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={`Hapus SUM ${editing?.sequence ?? ''}?`}
                description={`Nilai ${filledInEditing} siswa di SUM ini ikut terhapus permanen. Nomor SUM sesudahnya bergeser agar tetap sama dengan sheet SUM di template RDM.`}
                confirmLabel="Hapus"
                loading={busy}
                onConfirm={destroy}
            />
        </StaffLayout>
    );
}

ReportGradeSummative.layout = (page: ReactNode) => page;
