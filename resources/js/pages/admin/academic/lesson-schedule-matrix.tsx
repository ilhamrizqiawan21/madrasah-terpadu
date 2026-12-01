import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CircleAlert,
    Eye,
    Info,
    Redo2,
    Table2,
    Undo2,
} from 'lucide-react';
import type { KeyboardEvent, ReactNode } from 'react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import LessonScheduleController from '@/actions/App/Http/Controllers/Admin/LessonScheduleController';
import { EmptyState } from '@/components/app/empty-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };
type Period = {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string;
    is_lesson: boolean;
    kind_label: string;
};
type Cell = {
    classroom_id: number;
    period_id: number;
    subject_id: number;
    subject_code: string;
    subject: string;
    teacher_id: number;
    teachers: string;
    co_teacher_ids: number[];
    room_id: number | null;
    room: string | null;
};
type Choice = {
    subject_id: number;
    subject_code: string;
    subject: string;
    teacher_id: number;
    teacher: string;
    remaining: number | null;
};
type Content = {
    subject_id: number;
    teacher_id: number;
    co_teacher_ids: number[];
    room_id: number | null;
};
type Target = { weekday: number; classroomId: number; periodId: number };
type HistoryEntry = Target & {
    before: Content | null;
    after: Content | null;
};
type Level = 'error' | 'warning' | 'info';
type Issue = {
    level: Level;
    code: string;
    message: string;
    weekday: number | null;
    period_id: number | null;
    classroom_id: number | null;
};
type Load = {
    assignment_id: number;
    teacher: string;
    subject: string;
    classroom: string;
    classroom_id: number;
    target: number | null;
    placed: number;
    remaining: number | null;
};
type Check = {
    issues: Issue[];
    loads: Load[];
    summary: { errors: number; warnings: number; infos: number };
};

type Props = {
    unitOptions: Option[];
    unitId: number | null;
    days: { value: number; label: string }[];
    day: number;
    classrooms: { id: number; name: string }[];
    periods: Period[];
    cells: Cell[];
    options: Record<string, Choice[]>;
    check: Check | null;
};

const HISTORY_LIMIT = 100;
// Warna mapel dari token grafik (ADR-032), stabil per mapel.
const SUBJECT_TONES = [
    'border-l-chart-1 bg-chart-1/10',
    'border-l-chart-2 bg-chart-2/10',
    'border-l-chart-3 bg-chart-3/10',
    'border-l-chart-4 bg-chart-4/10',
    'border-l-chart-5 bg-chart-5/10',
    'border-l-chart-6 bg-chart-6/10',
];
const dot = (t: string) => t.slice(0, 5).replace(':', '.');
const key = (classroomId: number, periodId: number) =>
    `${classroomId}-${periodId}`;

const LEVEL = {
    error: {
        icon: CircleAlert,
        label: 'Galat',
        text: 'text-destructive',
        cell: 'border-destructive/50 bg-destructive/5',
    },
    warning: {
        icon: AlertTriangle,
        label: 'Peringatan',
        text: 'text-warning',
        cell: 'border-warning/60 bg-warning/10',
    },
    info: {
        icon: Info,
        label: 'Info',
        text: 'text-muted-foreground',
        cell: '',
    },
} as const;

export default function LessonScheduleMatrix({
    unitOptions,
    unitId,
    days,
    day,
    classrooms,
    periods,
    cells,
    options,
    check,
}: Props) {
    const [active, setActive] = useState<[number, number]>([0, 0]);
    const [editing, setEditing] = useState<{ query: string } | null>(null);
    const [saving, setSaving] = useState<string | null>(null);
    const [panel, setPanel] = useState<'issues' | 'loads'>('issues');
    const [history, setHistory] = useState<{
        done: HistoryEntry[];
        undone: HistoryEntry[];
    }>({ done: [], undone: [] });
    const gridRef = useRef<HTMLTableElement>(null);

    const byCell = useMemo(
        () => new Map(cells.map((c) => [key(c.classroom_id, c.period_id), c])),
        [cells],
    );
    // Tingkat masalah terburuk per sel pada hari ini.
    const cellLevel = useMemo(() => {
        const rank: Record<Level, number> = { error: 0, warning: 1, info: 2 };
        const map = new Map<string, Level>();
        check?.issues.forEach((i) => {
            if (
                i.weekday !== day ||
                i.classroom_id === null ||
                i.period_id === null
            ) {
                return;
            }
            const k = key(i.classroom_id, i.period_id);
            const prev = map.get(k);
            if (!prev || rank[i.level] < rank[prev]) {
                map.set(k, i.level);
            }
        });

        return map;
    }, [check, day]);

    const focusCell = (row: number, col: number) => {
        setActive([row, col]);
        gridRef.current
            ?.querySelector<HTMLElement>(`[data-cell="${row}-${col}"]`)
            ?.focus();
    };

    // Datang dari klik masalah di hari lain: ?focus=<rombel>-<jam>.
    useEffect(() => {
        const target = new URLSearchParams(window.location.search).get('focus');
        if (!target) {
            return;
        }
        const [classroomId, periodId] = target.split('-').map(Number);
        const row = periods.findIndex((p) => p.id === periodId);
        const col = classrooms.findIndex((c) => c.id === classroomId);
        if (row >= 0 && col >= 0) {
            focusCell(row, col);
        }
        // Hanya saat hari/unit berganti.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [day, unitId]);

    const go = (query: Record<string, string>) =>
        router.get(LessonScheduleController.matrix.url(), query, {
            preserveScroll: true,
            // Riwayat urungkan tetap ada saat pindah hari.
            preserveState: true,
            replace: true,
        });

    const jumpTo = (issue: Issue) => {
        if (issue.classroom_id === null) {
            return;
        }
        if (issue.weekday === null || issue.period_id === null) {
            const col = classrooms.findIndex(
                (c) => c.id === issue.classroom_id,
            );
            if (col >= 0) {
                focusCell(active[0], col);
            }

            return;
        }
        if (issue.weekday !== day) {
            go({
                unit: String(unitId ?? ''),
                day: String(issue.weekday),
                focus: key(issue.classroom_id, issue.period_id),
            });

            return;
        }
        const row = periods.findIndex((p) => p.id === issue.period_id);
        const col = classrooms.findIndex((c) => c.id === issue.classroom_id);
        if (row >= 0 && col >= 0) {
            focusCell(row, col);
        }
    };

    const firstError = (errors: Record<string, string>) =>
        Object.values(errors)[0] ?? 'Jadwal gagal disimpan.';

    const contentOf = (cell: Cell | undefined): Content | null =>
        cell
            ? {
                  subject_id: cell.subject_id,
                  teacher_id: cell.teacher_id,
                  co_teacher_ids: cell.co_teacher_ids,
                  room_id: cell.room_id,
              }
            : null;

    /** Menulis satu sel lewat endpoint plot/clear; record=false untuk urungkan/ulangi. */
    const apply = (
        target: Target,
        content: Content | null,
        before: Content | null,
        record: boolean,
        after?: () => void,
    ) => {
        const k = key(target.classroomId, target.periodId);
        const base = {
            classroom_id: target.classroomId,
            weekday: target.weekday,
            lesson_period_id: target.periodId,
        };
        setSaving(k);
        router.post(
            content
                ? LessonScheduleController.plot.url()
                : LessonScheduleController.clear.url(),
            content
                ? {
                      ...base,
                      subject_id: content.subject_id,
                      teacher_id: content.teacher_id,
                      co_teacher_ids: content.co_teacher_ids,
                      // Ruang hanya dikirim saat memulihkan; simpan biasa mempertahankan ruang sel.
                      ...(record ? {} : { room_id: content.room_id }),
                  }
                : base,
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    if (record) {
                        setHistory((h) => ({
                            done: [
                                ...h.done,
                                { ...target, before, after: content },
                            ].slice(-HISTORY_LIMIT),
                            undone: [],
                        }));
                    }
                    after?.();
                },
                onError: (errors) => toast.error(firstError(errors)),
                onFinish: () => setSaving(null),
            },
        );
    };

    const targetAt = (row: number, col: number): Target => ({
        weekday: day,
        classroomId: classrooms[col].id,
        periodId: periods[row].id,
    });

    const save = (row: number, col: number, choice: Choice) => {
        const target = targetAt(row, col);
        const before = contentOf(
            byCell.get(key(target.classroomId, target.periodId)),
        );
        setEditing(null);
        focusCell(row, col);
        apply(
            target,
            {
                subject_id: choice.subject_id,
                teacher_id: choice.teacher_id,
                co_teacher_ids: [],
                room_id: before?.room_id ?? null,
            },
            before,
            true,
        );
    };

    const clear = (row: number, col: number) => {
        const target = targetAt(row, col);
        const before = contentOf(
            byCell.get(key(target.classroomId, target.periodId)),
        );
        if (!before) {
            return;
        }
        apply(target, null, before, true);
    };

    const undo = () => {
        const last = history.done.at(-1);
        if (!last || saving) {
            return;
        }
        apply(last, last.before, last.after, false, () =>
            setHistory((h) => ({
                done: h.done.slice(0, -1),
                undone: [...h.undone, last],
            })),
        );
    };

    const redo = () => {
        const next = history.undone.at(-1);
        if (!next || saving) {
            return;
        }
        apply(next, next.after, next.before, false, () =>
            setHistory((h) => ({
                done: [...h.done, next],
                undone: h.undone.slice(0, -1),
            })),
        );
    };

    const onCellKey = (e: KeyboardEvent, row: number, col: number) => {
        const mod = e.ctrlKey || e.metaKey;
        if (mod && e.key.toLowerCase() === 'z') {
            e.preventDefault();
            if (e.shiftKey) {
                redo();
            } else {
                undo();
            }

            return;
        }
        if (mod && e.key.toLowerCase() === 'y') {
            e.preventDefault();
            redo();

            return;
        }
        const moves: Record<string, [number, number]> = {
            ArrowUp: [-1, 0],
            ArrowDown: [1, 0],
            ArrowLeft: [0, -1],
            ArrowRight: [0, 1],
        };
        if (moves[e.key]) {
            e.preventDefault();
            const [dr, dc] = moves[e.key];
            focusCell(
                Math.min(Math.max(row + dr, 0), periods.length - 1),
                Math.min(Math.max(col + dc, 0), classrooms.length - 1),
            );

            return;
        }
        if (!periods[row]?.is_lesson) {
            return;
        }
        if (e.key === 'Delete' || e.key === 'Backspace') {
            e.preventDefault();
            clear(row, col);
        } else if (e.key === 'Enter' || e.key === 'F2') {
            e.preventDefault();
            setEditing({ query: '' });
        } else if (
            e.key.length === 1 &&
            !e.ctrlKey &&
            !e.metaKey &&
            !e.altKey
        ) {
            e.preventDefault();
            setEditing({ query: e.key });
        }
    };

    const dayIssues = check?.issues ?? [];
    const loads = (check?.loads ?? []).filter((l) => l.target !== null);
    const ready =
        unitId !== null && classrooms.length > 0 && periods.length > 0;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akademik', href: '#' },
                {
                    title: 'Jadwal Pelajaran',
                    href: LessonScheduleController.schedule.url(),
                },
                {
                    title: 'Susun Jadwal',
                    href: LessonScheduleController.matrix.url(),
                },
            ]}
        >
            <Head title="Susun Jadwal" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Susun Jadwal"
                    description="Semua rombel satu unit per hari. Pilih sel lalu ketik kode mapel atau nama guru; Delete mengosongkan sel."
                    actions={
                        <>
                            {unitId !== null && (
                                <>
                                    <Button asChild variant="outline">
                                        <a
                                            href={LessonScheduleController.master.url(
                                                {
                                                    query: {
                                                        unit: String(unitId),
                                                        export: 'pdf',
                                                        preview: '1',
                                                    },
                                                },
                                            )}
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            <Eye
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Pratinjau cetak induk
                                        </a>
                                    </Button>
                                    <ExportButtons
                                        pdfHref={LessonScheduleController.master.url(
                                            {
                                                query: {
                                                    unit: String(unitId),
                                                    export: 'pdf',
                                                },
                                            },
                                        )}
                                        excelHref={LessonScheduleController.master.url(
                                            {
                                                query: {
                                                    unit: String(unitId),
                                                    export: 'excel',
                                                },
                                            },
                                        )}
                                    />
                                </>
                            )}
                            <Button asChild variant="soft">
                                <Link
                                    href={LessonScheduleController.schedule.url(
                                        {
                                            query: {
                                                unit: String(unitId ?? ''),
                                            },
                                        },
                                    )}
                                >
                                    <Table2
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Jadwal per rombel
                                </Link>
                            </Button>
                        </>
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={unitId === null ? undefined : String(unitId)}
                        onValueChange={(v) => go({ unit: v })}
                    >
                        <SelectTrigger
                            className="w-full @lg:w-56"
                            aria-label="Pilih unit"
                        >
                            <SelectValue placeholder="Pilih unit" />
                        </SelectTrigger>
                        <SelectContent>
                            {unitOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <div className="flex gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={undo}
                            disabled={history.done.length === 0 || !!saving}
                            aria-label="Urungkan (Ctrl+Z)"
                            title="Urungkan (Ctrl+Z)"
                        >
                            <Undo2 className="size-4" strokeWidth={1.75} />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={redo}
                            disabled={history.undone.length === 0 || !!saving}
                            aria-label="Ulangi (Ctrl+Y)"
                            title="Ulangi (Ctrl+Y)"
                        >
                            <Redo2 className="size-4" strokeWidth={1.75} />
                        </Button>
                    </div>
                    <div
                        role="tablist"
                        aria-label="Hari"
                        className="flex flex-wrap gap-1 rounded-lg border border-border bg-card p-1"
                    >
                        {days.map((d) => (
                            <button
                                key={d.value}
                                type="button"
                                role="tab"
                                aria-selected={d.value === day}
                                onClick={() =>
                                    go({
                                        unit: String(unitId ?? ''),
                                        day: String(d.value),
                                    })
                                }
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    d.value === day
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                {d.label}
                            </button>
                        ))}
                    </div>
                </div>

                {!ready ? (
                    <EmptyState
                        title={
                            classrooms.length === 0
                                ? 'Belum ada rombel aktif'
                                : 'Belum ada jam pelajaran di hari ini'
                        }
                        description={
                            classrooms.length === 0
                                ? 'Buat rombel tahun ajaran aktif di menu Kelas & Wali Kelas.'
                                : 'Tambahkan slot jam untuk unit ini, atau periksa hari sekolah di Kalender Sekolah.'
                        }
                        action={
                            classrooms.length > 0 ? (
                                <Button asChild variant="outline">
                                    <Link
                                        href={LessonScheduleController.periods.url()}
                                    >
                                        Buka Jam Pelajaran
                                    </Link>
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <div className="grid gap-4 @5xl:grid-cols-[minmax(0,1fr)_20rem]">
                        <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                            <table
                                ref={gridRef}
                                role="grid"
                                aria-label={`Jadwal ${days.find((d) => d.value === day)?.label ?? ''}`}
                                className="w-full border-collapse text-sm"
                                style={{
                                    minWidth: `${7 + classrooms.length * 8.5}rem`,
                                }}
                            >
                                <thead>
                                    <tr className="border-b border-border">
                                        <th className="sticky left-0 z-10 w-28 bg-card px-3 py-2">
                                            Jam
                                        </th>
                                        {classrooms.map((c) => (
                                            <th
                                                key={c.id}
                                                className="px-2 py-2"
                                            >
                                                {c.name}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {periods.map((p, row) => (
                                        <tr
                                            key={p.id}
                                            className={
                                                p.is_lesson
                                                    ? undefined
                                                    : 'bg-muted/40'
                                            }
                                        >
                                            <th
                                                scope="row"
                                                className={cn(
                                                    'sticky left-0 z-10 px-3 py-1.5 text-center font-medium',
                                                    p.is_lesson
                                                        ? 'bg-card'
                                                        : 'bg-muted',
                                                )}
                                            >
                                                <div>{p.name}</div>
                                                <div className="text-xs font-normal text-muted-foreground tabular-nums">
                                                    {dot(p.starts_at)}–
                                                    {dot(p.ends_at)}
                                                </div>
                                            </th>
                                            {classrooms.map((c, col) => {
                                                const k = key(c.id, p.id);
                                                const cell = byCell.get(k);
                                                const level = cellLevel.get(k);
                                                const isActive =
                                                    active[0] === row &&
                                                    active[1] === col;
                                                const LevelIcon = level
                                                    ? LEVEL[level].icon
                                                    : null;

                                                return (
                                                    <td
                                                        key={c.id}
                                                        className="relative p-1"
                                                    >
                                                        <div
                                                            role="gridcell"
                                                            data-cell={`${row}-${col}`}
                                                            tabIndex={
                                                                isActive
                                                                    ? 0
                                                                    : -1
                                                            }
                                                            aria-label={`${c.name}, ${p.name}: ${p.is_lesson ? (cell ? `${cell.subject}, ${cell.teachers}` : 'kosong') : p.kind_label}${level ? `, ${LEVEL[level].label.toLowerCase()}` : ''}`}
                                                            aria-busy={
                                                                saving === k
                                                            }
                                                            onFocus={() =>
                                                                setActive([
                                                                    row,
                                                                    col,
                                                                ])
                                                            }
                                                            onClick={() =>
                                                                focusCell(
                                                                    row,
                                                                    col,
                                                                )
                                                            }
                                                            onDoubleClick={() =>
                                                                p.is_lesson &&
                                                                setEditing({
                                                                    query: '',
                                                                })
                                                            }
                                                            onKeyDown={(e) =>
                                                                onCellKey(
                                                                    e,
                                                                    row,
                                                                    col,
                                                                )
                                                            }
                                                            className={cn(
                                                                'flex min-h-12 cursor-default flex-col justify-center rounded-md border border-transparent px-2 py-1 text-center outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                                                !p.is_lesson &&
                                                                    'text-xs text-muted-foreground',
                                                                p.is_lesson &&
                                                                    cell &&
                                                                    cn(
                                                                        'border-l-4',
                                                                        SUBJECT_TONES[
                                                                            cell.subject_id %
                                                                                SUBJECT_TONES.length
                                                                        ],
                                                                    ),
                                                                level &&
                                                                    LEVEL[level]
                                                                        .cell,
                                                                saving === k &&
                                                                    'opacity-60',
                                                            )}
                                                        >
                                                            {!p.is_lesson ? (
                                                                p.kind_label
                                                            ) : cell ? (
                                                                <>
                                                                    <span className="flex items-center justify-center gap-1 font-medium">
                                                                        {LevelIcon && (
                                                                            <LevelIcon
                                                                                aria-hidden
                                                                                className={cn(
                                                                                    'size-3.5 shrink-0',
                                                                                    LEVEL[
                                                                                        level!
                                                                                    ]
                                                                                        .text,
                                                                                )}
                                                                                strokeWidth={
                                                                                    2
                                                                                }
                                                                            />
                                                                        )}
                                                                        {
                                                                            cell.subject_code
                                                                        }
                                                                    </span>
                                                                    <span className="line-clamp-1 text-xs text-muted-foreground">
                                                                        {
                                                                            cell.teachers
                                                                        }
                                                                    </span>
                                                                </>
                                                            ) : (
                                                                <span className="text-xs text-muted-foreground/60">
                                                                    —
                                                                </span>
                                                            )}
                                                        </div>
                                                        {isActive &&
                                                            editing && (
                                                                <CellEditor
                                                                    initial={
                                                                        editing.query
                                                                    }
                                                                    choices={
                                                                        options[
                                                                            String(
                                                                                c.id,
                                                                            )
                                                                        ] ?? []
                                                                    }
                                                                    label={`${c.name}, ${p.name}`}
                                                                    onPick={(
                                                                        choice,
                                                                    ) =>
                                                                        save(
                                                                            row,
                                                                            col,
                                                                            choice,
                                                                        )
                                                                    }
                                                                    onCancel={() => {
                                                                        setEditing(
                                                                            null,
                                                                        );
                                                                        focusCell(
                                                                            row,
                                                                            col,
                                                                        );
                                                                    }}
                                                                />
                                                            )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <aside
                            aria-label="Pemeriksaan jadwal"
                            className="space-y-3 rounded-xl border border-border bg-card p-3 shadow-xs @5xl:sticky @5xl:top-4 @5xl:max-h-[calc(100vh-6rem)] @5xl:self-start @5xl:overflow-y-auto"
                        >
                            <div
                                role="tablist"
                                aria-label="Panel"
                                className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1 text-sm"
                            >
                                {(
                                    [
                                        [
                                            'issues',
                                            `Masalah (${dayIssues.length})`,
                                        ],
                                        ['loads', 'Sisa jam'],
                                    ] as const
                                ).map(([value, label]) => (
                                    <button
                                        key={value}
                                        type="button"
                                        role="tab"
                                        aria-selected={panel === value}
                                        onClick={() => setPanel(value)}
                                        className={cn(
                                            'rounded-md px-2 py-1 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                            panel === value
                                                ? 'bg-card font-medium shadow-xs'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>

                            {panel === 'issues' ? (
                                <IssueList
                                    check={check}
                                    days={days}
                                    onJump={jumpTo}
                                />
                            ) : (
                                <LoadList loads={loads} />
                            )}
                        </aside>
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}

function IssueList({
    check,
    days,
    onJump,
}: {
    check: Check | null;
    days: { value: number; label: string }[];
    onJump: (i: Issue) => void;
}) {
    if (!check || check.issues.length === 0) {
        return (
            <p className="px-1 py-4 text-center text-sm text-muted-foreground">
                Tidak ada masalah. Bentrok guru, ruang, ketersediaan, dan beban
                jam sudah diperiksa.
            </p>
        );
    }

    return (
        <>
            <p className="px-1 text-xs text-muted-foreground">
                {check.summary.errors} galat · {check.summary.warnings}{' '}
                peringatan · {check.summary.infos} info
            </p>
            <ul className="space-y-1">
                {check.issues.map((issue, i) => {
                    const Icon = LEVEL[issue.level].icon;
                    const dayLabel = days.find(
                        (d) => d.value === issue.weekday,
                    )?.label;

                    return (
                        <li key={i}>
                            <button
                                type="button"
                                onClick={() => onJump(issue)}
                                disabled={issue.classroom_id === null}
                                className="flex w-full gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default"
                            >
                                <Icon
                                    className={cn(
                                        'mt-0.5 size-4 shrink-0',
                                        LEVEL[issue.level].text,
                                    )}
                                    strokeWidth={1.75}
                                    aria-label={LEVEL[issue.level].label}
                                />
                                <span>
                                    {issue.message}
                                    {dayLabel && (
                                        <span className="sr-only">
                                            {' '}
                                            Buka {dayLabel}.
                                        </span>
                                    )}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </>
    );
}

function LoadList({ loads }: { loads: Load[] }) {
    if (loads.length === 0) {
        return (
            <p className="px-1 py-4 text-center text-sm text-muted-foreground">
                Belum ada target jam per minggu. Isi kolom Jam/minggu di
                penugasan guru (menu Mata Pelajaran).
            </p>
        );
    }

    return (
        <table className="w-full text-sm">
            <thead>
                <tr className="text-xs">
                    <th className="px-1 py-1">Mapel · rombel</th>
                    <th className="px-1 py-1">Terpasang</th>
                    <th className="px-1 py-1">Sisa</th>
                </tr>
            </thead>
            <tbody className="divide-y divide-border">
                {loads.map((l) => (
                    <tr key={l.assignment_id}>
                        <td className="px-1 py-1.5 text-left">
                            <div className="font-medium">
                                {l.subject} · {l.classroom}
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {l.teacher}
                            </div>
                        </td>
                        <td className="px-1 py-1.5 text-right tabular-nums">
                            {l.placed}/{l.target}
                        </td>
                        <td
                            className={cn(
                                'px-1 py-1.5 text-center font-medium tabular-nums',
                                l.remaining === 0 &&
                                    'font-normal text-muted-foreground',
                            )}
                        >
                            {l.remaining !== null && l.remaining < 0
                                ? `lebih ${-l.remaining}`
                                : l.remaining}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/** Kotak ketik-untuk-cari di dalam sel (pola combobox). */
function CellEditor({
    initial,
    choices,
    label,
    onPick,
    onCancel,
}: {
    initial: string;
    choices: Choice[];
    label: string;
    onPick: (c: Choice) => void;
    onCancel: () => void;
}) {
    const [query, setQuery] = useState(initial);
    const [index, setIndex] = useState(0);
    const q = query.trim().toLowerCase();
    const filtered = choices.filter(
        (c) =>
            q === '' ||
            c.subject_code.toLowerCase().startsWith(q) ||
            c.subject.toLowerCase().includes(q) ||
            c.teacher.toLowerCase().includes(q),
    );
    const current = Math.min(index, Math.max(filtered.length - 1, 0));
    const listId = 'cell-editor-list';

    const onKey = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setIndex(Math.min(current + 1, filtered.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setIndex(Math.max(current - 1, 0));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (filtered[current]) {
                onPick(filtered[current]);
            }
        } else if (e.key === 'Escape') {
            e.preventDefault();
            onCancel();
        }
    };

    return (
        <div className="absolute top-0 left-0 z-30 w-72 rounded-lg border border-border bg-popover p-1.5 text-left shadow-lg">
            <input
                autoFocus
                role="combobox"
                aria-expanded
                aria-controls={listId}
                aria-activedescendant={
                    filtered[current] ? `${listId}-${current}` : undefined
                }
                aria-label={`Isi ${label}`}
                value={query}
                onChange={(e) => {
                    setQuery(e.target.value);
                    setIndex(0);
                }}
                onKeyDown={onKey}
                onBlur={onCancel}
                placeholder="Kode mapel atau nama guru"
                className="h-8 w-full rounded-md border border-input bg-background px-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
            <ul
                id={listId}
                role="listbox"
                className="mt-1 max-h-60 overflow-y-auto"
            >
                {filtered.length === 0 ? (
                    <li className="px-2 py-2 text-xs text-muted-foreground">
                        {choices.length === 0
                            ? 'Rombel ini belum punya penugasan guru. Tambahkan di menu Mata Pelajaran.'
                            : 'Tidak ada penugasan yang cocok.'}
                    </li>
                ) : (
                    filtered.map((c, i) => (
                        <li
                            key={`${c.subject_id}-${c.teacher_id}`}
                            id={`${listId}-${i}`}
                            role="option"
                            aria-selected={i === current}
                            onMouseDown={(e) => {
                                e.preventDefault();
                                onPick(c);
                            }}
                            onMouseEnter={() => setIndex(i)}
                            className={cn(
                                'flex cursor-pointer items-center justify-between gap-2 rounded-md px-2 py-1.5 text-sm',
                                i === current && 'bg-muted',
                            )}
                        >
                            <span className="min-w-0">
                                <span className="font-medium">
                                    {c.subject_code}
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    {c.subject}
                                </span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {c.teacher}
                                </span>
                            </span>
                            {c.remaining !== null && (
                                <span
                                    className={cn(
                                        'shrink-0 text-xs tabular-nums',
                                        c.remaining <= 0
                                            ? 'text-muted-foreground'
                                            : 'text-foreground',
                                    )}
                                >
                                    sisa {c.remaining}
                                </span>
                            )}
                        </li>
                    ))
                )}
            </ul>
        </div>
    );
}

LessonScheduleMatrix.layout = (page: ReactNode) => page;
