import { Head, router, useForm } from '@inertiajs/react';
import {
    FileSpreadsheet,
    LockOpen,
    Pencil,
    Plus,
    Save,
    Send,
    Settings2,
    Trash2,
} from 'lucide-react';
import type { FormEvent, KeyboardEvent, ReactNode } from 'react';
import { useEffect, useMemo, useState } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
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
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes/admin';

type Term = 'mid' | 'final';

type Scope = {
    id: number;
    sequence: number;
    summary: string;
    kktp: number;
    include_in_mid: boolean;
    learning_objective_id: number | null;
    counted: boolean;
};

type StudentRow = {
    student_id: number;
    nis: string;
    nisn: string | null;
    name: string;
    scores: Record<string, string | null>;
    mid_test: string | null;
    final_test: string | null;
    report_score: number | null;
    achievement: string | null;
    achievement_label: string | null;
    description: string | null;
    description_edited: boolean;
    status: string;
};

type Config = {
    kktp: number;
    mid_weight_summative: number;
    mid_weight_test: number;
    final_weight_summative: number;
    final_weight_mid_test: number;
    final_weight_final_test: number;
};

type Props = {
    assignment: {
        id: number;
        subject: string;
        classroom: string;
        teacher: string;
        academic_year: string;
    };
    term: Term;
    terms: { value: Term; label: string; code: string }[];
    sheet: {
        config: Config;
        weights: { summative: number; mid_test: number; final_test: number };
        scopes: Scope[];
        students: StudentRow[];
        submitted_at: string | null;
        locked: boolean;
        complete: boolean;
    };
    intervals: { value: string; label: string; min: number; max: number }[];
    objectives: { id: number; label: string; description: string }[];
    descriptionMax: number;
    can: { edit: boolean; reopen: boolean };
};

type Draft = Record<number, { scores: Record<string, string>; test: string }>;

const NO_OBJECTIVE = 'none';

const achievementVariant: Record<
    string,
    'success' | 'default' | 'warning' | 'destructive'
> = {
    very_good: 'success',
    good: 'default',
    fair: 'warning',
    not_achieved: 'destructive',
};

/** Nilai dari server ("85.00") ditampilkan tanpa nol di belakang koma ("85"). */
function display(value: string | null): string {
    if (value === null) {
        return '';
    }

    return String(Number(value));
}

function draftFrom(rows: StudentRow[], term: Term): Draft {
    return Object.fromEntries(
        rows.map((r) => [
            r.student_id,
            {
                scores: Object.fromEntries(
                    Object.entries(r.scores).map(([id, v]) => [id, display(v)]),
                ),
                test: display(term === 'mid' ? r.mid_test : r.final_test),
            },
        ]),
    );
}

/** Enter/↓ pindah ke baris berikutnya pada kolom yang sama, ↑ ke baris sebelumnya. */
function moveFocus(event: KeyboardEvent<HTMLInputElement>): void {
    const step =
        event.key === 'Enter' || event.key === 'ArrowDown'
            ? 1
            : event.key === 'ArrowUp'
              ? -1
              : 0;

    if (step === 0) {
        return;
    }

    event.preventDefault();
    const { row, col } = event.currentTarget.dataset;
    document
        .querySelector<HTMLInputElement>(
            `input[data-col="${col}"][data-row="${Number(row) + step}"]`,
        )
        ?.focus();
}

export default function ReportGradeSheet({
    assignment,
    term,
    terms,
    sheet,
    intervals,
    objectives,
    descriptionMax,
    can,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const submitted = sheet.submitted_at !== null;
    const midSubmittedLocksScope = (scope: Scope): boolean =>
        submitted && (term === 'final' || scope.include_in_mid);
    const editable = can.edit && !submitted;

    const [draft, setDraft] = useState<Draft>(() =>
        draftFrom(sheet.students, term),
    );
    const [saving, setSaving] = useState(false);
    const [scoreErrors, setScoreErrors] = useState<string[]>([]);

    useEffect(() => {
        setDraft(draftFrom(sheet.students, term));
    }, [sheet.students, term]);

    const original = useMemo(
        () => draftFrom(sheet.students, term),
        [sheet.students, term],
    );
    const dirtyCount = useMemo(() => {
        let count = 0;

        for (const [id, row] of Object.entries(draft)) {
            const base = original[Number(id)];

            if (!base) {
                continue;
            }

            count += Object.entries(row.scores).filter(
                ([scopeId, v]) => v !== (base.scores[scopeId] ?? ''),
            ).length;
            count += row.test !== base.test ? 1 : 0;
        }

        return count;
    }, [draft, original]);

    const setCell = (
        studentId: number,
        patch: { scopeId?: number; value: string },
    ): void => {
        setDraft((prev) => {
            const row = prev[studentId];

            return {
                ...prev,
                [studentId]:
                    patch.scopeId === undefined
                        ? { ...row, test: patch.value }
                        : {
                              ...row,
                              scores: {
                                  ...row.scores,
                                  [patch.scopeId]: patch.value,
                              },
                          },
            };
        });
    };

    const saveScores = (): void => {
        router.put(
            ReportGradeController.updateScores.url(assignment.id),
            {
                term,
                entries: Object.entries(draft).map(([id, row]) => ({
                    student_id: Number(id),
                    scores: Object.fromEntries(
                        Object.entries(row.scores).map(([scopeId, v]) => [
                            scopeId,
                            v.trim() === '' ? null : v.replace(',', '.'),
                        ]),
                    ),
                    test:
                        row.test.trim() === ''
                            ? null
                            : row.test.replace(',', '.'),
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setScoreErrors([]),
                onError: (errors) =>
                    setScoreErrors([...new Set(Object.values(errors))]),
            },
        );
    };

    // Pengaturan KKTP & bobot
    const [configOpen, setConfigOpen] = useState(false);
    const configForm = useForm<Config>(sheet.config);

    const openConfig = (): void => {
        configForm.setData(sheet.config);
        configForm.clearErrors();
        setConfigOpen(true);
    };

    const submitConfig = (event: FormEvent): void => {
        event.preventDefault();
        configForm.put(ReportGradeController.updateConfig.url(assignment.id), {
            preserveScroll: true,
            onSuccess: () => setConfigOpen(false),
        });
    };

    // Lingkup materi
    const [scopeOpen, setScopeOpen] = useState(false);
    const [editingScope, setEditingScope] = useState<Scope | null>(null);
    const [deletingScope, setDeletingScope] = useState<Scope | null>(null);
    const [deleting, setDeleting] = useState(false);
    const scopeForm = useForm({
        summary: '',
        kktp: sheet.config.kktp,
        include_in_mid: true,
        learning_objective_id: NO_OBJECTIVE,
    });

    const openScope = (scope: Scope | null): void => {
        setEditingScope(scope);
        scopeForm.clearErrors();
        scopeForm.setData({
            summary: scope?.summary ?? '',
            kktp: scope?.kktp ?? sheet.config.kktp,
            include_in_mid: scope?.include_in_mid ?? term === 'mid',
            learning_objective_id: scope?.learning_objective_id
                ? String(scope.learning_objective_id)
                : NO_OBJECTIVE,
        });
        setScopeOpen(true);
    };

    const submitScope = (event: FormEvent): void => {
        event.preventDefault();
        scopeForm.transform((data) => ({
            ...data,
            learning_objective_id:
                data.learning_objective_id === NO_OBJECTIVE
                    ? null
                    : Number(data.learning_objective_id),
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => setScopeOpen(false),
        };

        if (editingScope) {
            scopeForm.put(
                ReportGradeController.updateScope.url({
                    assignment: assignment.id,
                    scope: editingScope.id,
                }),
                options,
            );
        } else {
            scopeForm.post(
                ReportGradeController.storeScope.url(assignment.id),
                options,
            );
        }
    };

    const deleteScope = (): void => {
        if (!deletingScope) {
            return;
        }

        router.delete(
            ReportGradeController.destroyScope.url({
                assignment: assignment.id,
                scope: deletingScope.id,
            }),
            {
                preserveScroll: true,
                onStart: () => setDeleting(true),
                onFinish: () => setDeleting(false),
                onSuccess: () => setDeletingScope(null),
            },
        );
    };

    // Deskripsi capaian
    const [describing, setDescribing] = useState<StudentRow | null>(null);
    const descriptionForm = useForm({ term, description: '' });

    const openDescription = (row: StudentRow): void => {
        descriptionForm.clearErrors();
        descriptionForm.setData({
            term,
            description: row.description_edited ? (row.description ?? '') : '',
        });
        setDescribing(row);
    };

    const submitDescription = (event: FormEvent): void => {
        event.preventDefault();

        if (!describing) {
            return;
        }

        descriptionForm.put(
            ReportGradeController.updateDescription.url({
                assignment: assignment.id,
                student: describing.student_id,
            }),
            { preserveScroll: true, onSuccess: () => setDescribing(null) },
        );
    };

    // Kirim / buka kiriman
    const [confirmSubmit, setConfirmSubmit] = useState(false);
    const [confirmReopen, setConfirmReopen] = useState(false);
    const [sending, setSending] = useState(false);
    const missingScores = sheet.students.filter(
        (s) => s.report_score === null,
    ).length;

    const send = (reopen: boolean): void => {
        const url = reopen
            ? ReportGradeController.reopen.url(assignment.id)
            : ReportGradeController.submit.url(assignment.id);
        const options = {
            preserveScroll: true,
            onStart: () => setSending(true),
            onFinish: () => setSending(false),
            onSuccess: () => {
                setConfirmSubmit(false);
                setConfirmReopen(false);
            },
        };

        if (reopen) {
            router.delete(url, { ...options, data: { term } });
        } else {
            router.post(url, { term }, options);
        }
    };

    const testLabel = `Tes ${current.code}`;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Penilaian Rapor',
                    href: ReportGradeController.index.url(),
                },
                {
                    title: `${assignment.subject} · ${assignment.classroom}`,
                    href: ReportGradeController.show.url(assignment.id),
                },
            ]}
        >
            <Head
                title={`Nilai ${assignment.subject} ${assignment.classroom}`}
            />

            <div className="@container space-y-4">
                <PageHeader
                    title={`${assignment.subject} · ${assignment.classroom}`}
                    description={`${assignment.teacher} · ${assignment.academic_year}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="soft">
                                        <FileSpreadsheet
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Format RDM
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={ReportGradeController.exportRdm.url(
                                                assignment.id,
                                                { query: { jenis: 'sumatif' } },
                                            )}
                                        >
                                            Nilai sumatif (sheet SUM)
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={ReportGradeController.exportRdm.url(
                                                assignment.id,
                                                {
                                                    query: {
                                                        jenis: 'tes',
                                                        term,
                                                    },
                                                },
                                            )}
                                        >
                                            Nilai tes {current.code}
                                        </a>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            {can.edit && (
                                <Button variant="outline" onClick={openConfig}>
                                    <Settings2
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    KKTP & bobot
                                </Button>
                            )}
                            {can.edit && !submitted && (
                                <Button onClick={() => setConfirmSubmit(true)}>
                                    <Send
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Kirim nilai {current.code}
                                </Button>
                            )}
                            {can.reopen && submitted && !sheet.locked && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirmReopen(true)}
                                >
                                    <LockOpen
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Buka kiriman
                                </Button>
                            )}
                        </div>
                    }
                />

                <div
                    role="tablist"
                    aria-label="Jenis rapor"
                    className="inline-flex rounded-lg border bg-card p-1"
                >
                    {terms.map((t) => (
                        <button
                            key={t.value}
                            type="button"
                            role="tab"
                            aria-selected={t.value === term}
                            onClick={() =>
                                router.get(
                                    ReportGradeController.show.url(
                                        assignment.id,
                                    ),
                                    { term: t.value },
                                    { preserveScroll: true, replace: true },
                                )
                            }
                            className={cn(
                                'rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                t.value === term
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {t.label} ({t.code})
                        </button>
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                    {submitted ? (
                        <StatusBadge variant="success">
                            Terkirim {formatDateTime(sheet.submitted_at ?? '')}
                        </StatusBadge>
                    ) : (
                        <StatusBadge variant="muted">Belum dikirim</StatusBadge>
                    )}
                    {sheet.locked && (
                        <StatusBadge variant="attention">
                            Rapor rombel dikunci
                        </StatusBadge>
                    )}
                    <span>KKTP {sheet.config.kktp}</span>
                    <span>
                        Bobot LM {sheet.weights.summative}
                        {sheet.weights.mid_test > 0 &&
                            ` · STS ${sheet.weights.mid_test}`}
                        {sheet.weights.final_test > 0 &&
                            ` · ${current.code} ${sheet.weights.final_test}`}
                    </span>
                    <span className="tabular-nums">
                        {intervals
                            .map((i) => `${i.label} ${i.min}–${i.max}`)
                            .join(' · ')}
                    </span>
                </div>

                <section className="space-y-3 rounded-xl border bg-card p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-base font-semibold">
                            Lingkup materi
                        </h2>
                        {can.edit && (
                            <Button
                                size="sm"
                                variant="soft"
                                onClick={() => openScope(null)}
                            >
                                <Plus className="size-4" strokeWidth={1.75} />
                                Tambah lingkup materi
                            </Button>
                        )}
                    </div>
                    {sheet.scopes.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada lingkup materi. Setiap lingkup materi
                            menjadi satu sheet "SUM" di template RDM.
                        </p>
                    ) : (
                        <ol className="divide-y">
                            {sheet.scopes.map((scope) => (
                                <li
                                    key={scope.id}
                                    className="flex items-start gap-3 py-2"
                                >
                                    <span className="w-12 shrink-0 text-sm font-semibold tabular-nums">
                                        LM {scope.sequence}
                                    </span>
                                    <div className="min-w-0 flex-1 text-sm">
                                        <p>{scope.summary}</p>
                                        <p className="text-xs text-muted-foreground">
                                            KKTP {scope.kktp}
                                            {scope.include_in_mid
                                                ? ' · dihitung di STS'
                                                : ' · hanya rapor akhir'}
                                        </p>
                                    </div>
                                    {can.edit &&
                                        !midSubmittedLocksScope(scope) && (
                                            <div className="flex shrink-0 gap-1">
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label={`Ubah LM ${scope.sequence}`}
                                                            onClick={() =>
                                                                openScope(scope)
                                                            }
                                                        >
                                                            <Pencil className="size-4" />
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>
                                                        Ubah
                                                    </TooltipContent>
                                                </Tooltip>
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            className="text-destructive"
                                                            aria-label={`Hapus LM ${scope.sequence}`}
                                                            onClick={() =>
                                                                setDeletingScope(
                                                                    scope,
                                                                )
                                                            }
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>
                                                        Hapus
                                                    </TooltipContent>
                                                </Tooltip>
                                            </div>
                                        )}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-base font-semibold">Nilai siswa</h2>
                        {editable && sheet.students.length > 0 && (
                            <Button
                                onClick={saveScores}
                                disabled={saving || dirtyCount === 0}
                            >
                                <Save className="size-4" strokeWidth={1.75} />
                                {dirtyCount > 0
                                    ? `Simpan ${dirtyCount} perubahan`
                                    : 'Simpan nilai'}
                            </Button>
                        )}
                    </div>

                    {scoreErrors.length > 0 && (
                        <div
                            role="alert"
                            className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                        >
                            {scoreErrors.map((e) => (
                                <p key={e}>{e}</p>
                            ))}
                        </div>
                    )}

                    {sheet.students.length === 0 ? (
                        <EmptyState
                            title="Belum ada siswa aktif"
                            description="Siswa muncul setelah dimasukkan ke rombel ini pada semester yang sama."
                        />
                    ) : (
                        <div className="overflow-x-auto rounded-xl border bg-card">
                            <table className="w-full min-w-max border-collapse text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="w-10 px-2 py-2">No</th>
                                        <th className="sticky left-0 z-10 min-w-48 bg-card px-3 py-2">
                                            Nama siswa
                                        </th>
                                        {sheet.scopes.map((scope) => (
                                            <th
                                                key={scope.id}
                                                scope="col"
                                                className={cn(
                                                    'px-2 py-2',
                                                    !scope.counted &&
                                                        'text-muted-foreground',
                                                )}
                                                title={scope.summary}
                                            >
                                                LM {scope.sequence}
                                            </th>
                                        ))}
                                        <th className="px-2 py-2">
                                            {testLabel}
                                        </th>
                                        <th className="px-2 py-2">
                                            Nilai rapor
                                        </th>
                                        <th className="px-2 py-2">Predikat</th>
                                        <th className="min-w-72 px-3 py-2">
                                            Capaian kompetensi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sheet.students.map((row, index) => {
                                        const cells = draft[row.student_id];

                                        return (
                                            <tr
                                                key={row.student_id}
                                                className="border-b last:border-b-0"
                                            >
                                                <td className="px-2 py-1.5 text-center tabular-nums">
                                                    {index + 1}
                                                </td>
                                                <th
                                                    scope="row"
                                                    className="sticky left-0 z-10 bg-card px-3 py-1.5 text-left font-medium"
                                                >
                                                    {row.name}
                                                    <span className="block text-xs font-normal text-muted-foreground tabular-nums">
                                                        NISN {row.nisn ?? '—'}
                                                    </span>
                                                </th>
                                                {sheet.scopes.map(
                                                    (scope, col) => (
                                                        <td
                                                            key={scope.id}
                                                            className="px-1 py-1.5"
                                                        >
                                                            <Input
                                                                inputMode="decimal"
                                                                aria-label={`LM ${scope.sequence} ${row.name}`}
                                                                data-row={index}
                                                                data-col={col}
                                                                className="h-8 w-16 text-center tabular-nums"
                                                                value={
                                                                    cells
                                                                        ?.scores[
                                                                        scope.id
                                                                    ] ?? ''
                                                                }
                                                                disabled={
                                                                    !can.edit ||
                                                                    midSubmittedLocksScope(
                                                                        scope,
                                                                    )
                                                                }
                                                                onKeyDown={
                                                                    moveFocus
                                                                }
                                                                onChange={(e) =>
                                                                    setCell(
                                                                        row.student_id,
                                                                        {
                                                                            scopeId:
                                                                                scope.id,
                                                                            value: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                    ),
                                                )}
                                                <td className="px-1 py-1.5">
                                                    <Input
                                                        inputMode="decimal"
                                                        aria-label={`${testLabel} ${row.name}`}
                                                        data-row={index}
                                                        data-col="test"
                                                        className="h-8 w-16 text-center tabular-nums"
                                                        value={
                                                            cells?.test ?? ''
                                                        }
                                                        disabled={!editable}
                                                        onKeyDown={moveFocus}
                                                        onChange={(e) =>
                                                            setCell(
                                                                row.student_id,
                                                                {
                                                                    value: e
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                </td>
                                                <td className="px-2 py-1.5 text-center font-semibold tabular-nums">
                                                    {row.report_score ?? '—'}
                                                </td>
                                                <td className="px-2 py-1.5 text-center">
                                                    {row.achievement ? (
                                                        <StatusBadge
                                                            variant={
                                                                achievementVariant[
                                                                    row
                                                                        .achievement
                                                                ]
                                                            }
                                                        >
                                                            {
                                                                row.achievement_label
                                                            }
                                                        </StatusBadge>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            {row.status}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-1.5">
                                                    <div className="flex items-start gap-2">
                                                        <p className="line-clamp-2 flex-1 text-left text-xs">
                                                            {row.description ??
                                                                '—'}
                                                            {row.description_edited && (
                                                                <span className="ml-1 text-muted-foreground">
                                                                    (diubah
                                                                    guru)
                                                                </span>
                                                            )}
                                                        </p>
                                                        {editable &&
                                                            row.report_score !==
                                                                null && (
                                                                <Tooltip>
                                                                    <TooltipTrigger
                                                                        asChild
                                                                    >
                                                                        <Button
                                                                            size="icon"
                                                                            variant="ghost"
                                                                            className="size-7"
                                                                            aria-label={`Ubah deskripsi ${row.name}`}
                                                                            onClick={() =>
                                                                                openDescription(
                                                                                    row,
                                                                                )
                                                                            }
                                                                        >
                                                                            <Pencil className="size-3.5" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        Ubah
                                                                        deskripsi
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {sheet.students.length > 0 && (
                        <p className="text-xs text-muted-foreground">
                            Kosong berarti belum dinilai, bukan 0. Nilai rapor
                            dan deskripsi dihitung ulang setelah disimpan.
                        </p>
                    )}
                </section>
            </div>

            <FormDialog
                open={configOpen}
                onOpenChange={setConfigOpen}
                title="KKTP & bobot nilai rapor"
                description="Bobot tidak harus berjumlah 100. Komponen berbobot 0 tidak dihitung."
                onSubmit={submitConfig}
                processing={configForm.processing}
            >
                <div className="space-y-2">
                    <Label htmlFor="cfg-kktp">KKTP mapel</Label>
                    <Input
                        id="cfg-kktp"
                        type="number"
                        min={1}
                        max={100}
                        value={configForm.data.kktp}
                        onChange={(e) =>
                            configForm.setData('kktp', Number(e.target.value))
                        }
                    />
                    <InputError message={configForm.errors.kktp} />
                </div>
                <fieldset className="grid grid-cols-2 gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        Rapor STS
                    </legend>
                    {(
                        [
                            ['mid_weight_summative', 'Rerata LM'],
                            ['mid_weight_test', 'Tes STS'],
                        ] as const
                    ).map(([key, label]) => (
                        <div key={key} className="space-y-1">
                            <Label htmlFor={`cfg-${key}`}>{label}</Label>
                            <Input
                                id={`cfg-${key}`}
                                type="number"
                                min={0}
                                max={100}
                                value={configForm.data[key]}
                                onChange={(e) =>
                                    configForm.setData(
                                        key,
                                        Number(e.target.value),
                                    )
                                }
                            />
                            <InputError message={configForm.errors[key]} />
                        </div>
                    ))}
                </fieldset>
                <fieldset className="grid grid-cols-3 gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        Rapor akhir semester
                    </legend>
                    {(
                        [
                            ['final_weight_summative', 'Rerata LM'],
                            ['final_weight_mid_test', 'Tes STS'],
                            ['final_weight_final_test', 'Tes akhir'],
                        ] as const
                    ).map(([key, label]) => (
                        <div key={key} className="space-y-1">
                            <Label htmlFor={`cfg-${key}`}>{label}</Label>
                            <Input
                                id={`cfg-${key}`}
                                type="number"
                                min={0}
                                max={100}
                                value={configForm.data[key]}
                                onChange={(e) =>
                                    configForm.setData(
                                        key,
                                        Number(e.target.value),
                                    )
                                }
                            />
                            <InputError message={configForm.errors[key]} />
                        </div>
                    ))}
                </fieldset>
                <InputError
                    message={
                        (configForm.errors as Record<string, string>).config
                    }
                />
            </FormDialog>

            <FormDialog
                open={scopeOpen}
                onOpenChange={setScopeOpen}
                title={
                    editingScope
                        ? `Ubah LM ${editingScope.sequence}`
                        : 'Tambah lingkup materi'
                }
                onSubmit={submitScope}
                processing={scopeForm.processing}
            >
                {objectives.length > 0 && (
                    <div className="space-y-2">
                        <Label htmlFor="scope-objective">
                            Tujuan pembelajaran
                        </Label>
                        <Select
                            value={scopeForm.data.learning_objective_id}
                            onValueChange={(value) => {
                                const objective = objectives.find(
                                    (o) => String(o.id) === value,
                                );
                                scopeForm.setData((data) => ({
                                    ...data,
                                    learning_objective_id: value,
                                    summary:
                                        objective?.description ?? data.summary,
                                }));
                            }}
                        >
                            <SelectTrigger id="scope-objective">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NO_OBJECTIVE}>
                                    Tulis manual
                                </SelectItem>
                                {objectives.map((o) => (
                                    <SelectItem key={o.id} value={String(o.id)}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={scopeForm.errors.learning_objective_id}
                        />
                    </div>
                )}
                <div className="space-y-2">
                    <Label htmlFor="scope-summary">Ringkasan materi</Label>
                    <Textarea
                        id="scope-summary"
                        rows={3}
                        value={scopeForm.data.summary}
                        onChange={(e) =>
                            scopeForm.setData('summary', e.target.value)
                        }
                    />
                    <InputError message={scopeForm.errors.summary} />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="scope-kktp">KKTP lingkup materi</Label>
                    <Input
                        id="scope-kktp"
                        type="number"
                        min={1}
                        max={100}
                        value={scopeForm.data.kktp}
                        onChange={(e) =>
                            scopeForm.setData('kktp', Number(e.target.value))
                        }
                    />
                    <InputError message={scopeForm.errors.kktp} />
                </div>
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="scope-mid"
                        checked={scopeForm.data.include_in_mid}
                        onCheckedChange={(checked) =>
                            scopeForm.setData(
                                'include_in_mid',
                                checked === true,
                            )
                        }
                    />
                    <Label htmlFor="scope-mid">Dihitung di rapor STS</Label>
                </div>
                <InputError
                    message={(scopeForm.errors as Record<string, string>).scope}
                />
            </FormDialog>

            <FormDialog
                open={describing !== null}
                onOpenChange={(open) => !open && setDescribing(null)}
                title={`Deskripsi capaian · ${describing?.name ?? ''}`}
                description="Kosongkan untuk kembali memakai kalimat otomatis."
                onSubmit={submitDescription}
                processing={descriptionForm.processing}
            >
                {describing && !describing.description_edited && (
                    <p className="rounded-lg bg-muted p-3 text-sm">
                        {describing.description}
                    </p>
                )}
                <div className="space-y-2">
                    <Label htmlFor="desc-text">Deskripsi pengganti</Label>
                    <Textarea
                        id="desc-text"
                        rows={4}
                        maxLength={descriptionMax}
                        value={descriptionForm.data.description}
                        onChange={(e) =>
                            descriptionForm.setData(
                                'description',
                                e.target.value,
                            )
                        }
                    />
                    <p className="text-xs text-muted-foreground tabular-nums">
                        {descriptionForm.data.description.length}/
                        {descriptionMax}
                    </p>
                    <InputError message={descriptionForm.errors.description} />
                </div>
            </FormDialog>

            <ConfirmDialog
                open={deletingScope !== null}
                onOpenChange={(open) => !open && setDeletingScope(null)}
                title={`Hapus LM ${deletingScope?.sequence ?? ''}?`}
                description="Semua nilai siswa pada lingkup materi ini ikut terhapus. Urutan LM sesudahnya maju satu."
                confirmLabel="Hapus"
                variant="destructive"
                loading={deleting}
                onConfirm={deleteScope}
            />

            <ConfirmDialog
                open={confirmSubmit}
                onOpenChange={setConfirmSubmit}
                title={`Kirim nilai ${current.code}?`}
                description={
                    missingScores > 0
                        ? `${missingScores} siswa belum punya nilai rapor. Lengkapi dulu sebelum mengirim.`
                        : dirtyCount > 0
                          ? 'Ada perubahan yang belum disimpan. Simpan nilai lebih dulu.'
                          : 'Setelah dikirim, nilai tidak bisa diubah kecuali dibuka kembali oleh admin.'
                }
                confirmLabel="Kirim"
                loading={sending}
                onConfirm={() => send(false)}
            />

            <ConfirmDialog
                open={confirmReopen}
                onOpenChange={setConfirmReopen}
                title={`Buka kiriman nilai ${current.code}?`}
                description="Guru bisa mengubah nilai lagi dan harus mengirim ulang."
                confirmLabel="Buka kiriman"
                loading={sending}
                onConfirm={() => send(true)}
            />
        </StaffLayout>
    );
}

ReportGradeSheet.layout = (page: ReactNode) => page;
