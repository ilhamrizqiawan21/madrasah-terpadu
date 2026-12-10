import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import AssignmentController from '@/actions/App/Http/Controllers/Admin/AssignmentController';
import LessonScheduleController from '@/actions/App/Http/Controllers/Admin/LessonScheduleController';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { DashboardPanel } from '@/components/app/dashboard-panel';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import { cn } from '@/lib/utils';

export type TeacherToday = {
    key: string;
    starts_at: string;
    ends_at: string;
    period: string;
    subject: string;
    classroom: string;
    state: 'done' | 'now' | 'next' | 'upcoming';
    substitute: boolean;
    note: string | null;
};

export type TeacherDashboard = {
    today: { date: string; items: TeacherToday[] };
    to_grade: {
        total: number;
        items: {
            id: number;
            title: string;
            subject: string;
            classroom: string;
            waiting: number;
            due_at: string;
        }[];
    } | null;
    report: {
        term: 'mid' | 'final';
        code: string;
        assignments: number;
        submitted: number;
        items: {
            id: number;
            subject: string;
            classroom: string;
            students: number;
            missing: number;
        }[];
    } | null;
};

export type AttentionItem = {
    key: string;
    label: string;
    count: number;
    href: string;
};

/**
 * "Perlu tindakan": hitungan yang sama dengan lonceng topbar, tampil di badan beranda supaya
 * keputusan hari ini terbaca tanpa membuka lonceng. Tiap peran hanya mendapat butir miliknya.
 */
export function AttentionPanel() {
    const { attention } = usePage<{ attention?: AttentionItem[] }>().props;
    const items = (attention ?? []).filter((item) => item.count > 0);

    if (items.length === 0) {
        return null;
    }

    return (
        <DashboardPanel
            title="Perlu tindakan"
            meta={`${items.length} hal menunggu Anda`}
            tone="attention"
            bodyClassName="p-0 sm:p-0"
        >
            <ul className="divide-y divide-border">
                {items.map((item) => (
                    <li key={item.key}>
                        <Link
                            href={item.href}
                            className="flex min-h-11 items-center gap-3 px-4 py-2.5 text-sm transition-colors duration-150 hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset sm:px-5"
                        >
                            <span className="min-w-0 flex-1">{item.label}</span>
                            <span className="rounded-full bg-accent-attention/20 px-2 py-0.5 text-xs font-semibold tabular-nums">
                                {item.count}
                            </span>
                            <ChevronRight
                                className="size-4 text-muted-foreground"
                                aria-hidden
                            />
                        </Link>
                    </li>
                ))}
            </ul>
        </DashboardPanel>
    );
}

export function TeacherTodayPanel({
    today,
}: {
    today: TeacherDashboard['today'];
}) {
    const done = today.items.filter((i) => i.state === 'done').length;

    return (
        <DashboardPanel
            title="Mengajar hari ini"
            meta={
                today.items.length > 0
                    ? `${today.items.length} JP · ${done} selesai`
                    : undefined
            }
            action={{
                label: 'Jadwal saya',
                href: LessonScheduleController.mine(),
            }}
            bodyClassName="p-0 sm:p-0"
        >
            {today.items.length === 0 ? (
                <p className="px-4 py-4 text-sm text-muted-foreground sm:px-5">
                    Tidak ada jadwal mengajar hari ini.
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {today.items.map((item) => (
                        <li
                            key={item.key}
                            aria-current={
                                item.state === 'now' ? 'true' : undefined
                            }
                            className={cn(
                                'flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 sm:px-5',
                                item.state === 'now' &&
                                    'bg-primary/5 shadow-[inset_3px_0_0_var(--primary)]',
                                item.state === 'done' &&
                                    'text-muted-foreground',
                            )}
                        >
                            <div className="w-28 shrink-0 text-sm font-medium tabular-nums">
                                {item.starts_at}–{item.ends_at}
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium">
                                    {item.subject} · {item.classroom}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {item.period}
                                    {item.note && ` · ${item.note}`}
                                </p>
                            </div>
                            {item.state === 'now' && (
                                <StatusBadge variant="success">
                                    Sedang berlangsung
                                </StatusBadge>
                            )}
                            {item.state === 'next' && (
                                <StatusBadge variant="default">
                                    Berikutnya
                                </StatusBadge>
                            )}
                            {item.substitute && (
                                <StatusBadge variant="muted">
                                    Pengganti
                                </StatusBadge>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </DashboardPanel>
    );
}

export function TeacherToGradePanel({
    toGrade,
}: {
    toGrade: NonNullable<TeacherDashboard['to_grade']>;
}) {
    return (
        <DashboardPanel
            title="Tugas perlu dinilai"
            meta={
                toGrade.total > 0
                    ? `${toGrade.total} kiriman menunggu nilai`
                    : undefined
            }
            action={{
                label: 'Semua tugas',
                href: AssignmentController.index(),
            }}
            tone={toGrade.total > 0 ? 'attention' : 'default'}
            bodyClassName="p-0 sm:p-0"
        >
            {toGrade.items.length === 0 ? (
                <p className="px-4 py-4 text-sm text-muted-foreground sm:px-5">
                    Semua kiriman siswa sudah dinilai.
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {toGrade.items.map((item) => (
                        <li key={item.id}>
                            <Link
                                href={AssignmentController.submissions.url({
                                    assignment: item.id,
                                })}
                                className="flex min-h-11 items-center gap-3 px-4 py-2.5 transition-colors duration-150 hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset sm:px-5"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">
                                        {item.title}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {item.subject} · {item.classroom} ·
                                        tenggat <DateText value={item.due_at} />
                                    </span>
                                </span>
                                <span className="rounded-full bg-accent-attention/20 px-2 py-0.5 text-xs font-semibold tabular-nums">
                                    {item.waiting}
                                </span>
                                <ChevronRight
                                    className="size-4 text-muted-foreground"
                                    aria-hidden
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </DashboardPanel>
    );
}

export function TeacherReportPanel({
    report,
}: {
    report: NonNullable<TeacherDashboard['report']>;
}) {
    const allSent =
        report.assignments > 0 && report.submitted === report.assignments;

    return (
        <DashboardPanel
            title={`Nilai rapor ${report.code}`}
            meta={
                report.assignments > 0
                    ? `${report.submitted} dari ${report.assignments} mapel-kelas sudah dikirim`
                    : undefined
            }
            action={{
                label: 'Penilaian rapor',
                href: ReportGradeController.index.url({
                    query: { term: report.term },
                }),
            }}
            bodyClassName="p-0 sm:p-0"
        >
            {report.assignments === 0 ? (
                <p className="px-4 py-4 text-sm text-muted-foreground sm:px-5">
                    Belum ada mapel yang Anda ajar di semester ini.
                </p>
            ) : allSent ? (
                <p className="px-4 py-4 text-sm text-muted-foreground sm:px-5">
                    Semua nilai {report.code} sudah dikirim.
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {report.items.map((item) => (
                        <li key={item.id}>
                            <Link
                                href={ReportGradeController.show.url(item.id, {
                                    query: { term: report.term },
                                })}
                                className="flex min-h-11 items-center gap-3 px-4 py-2.5 transition-colors duration-150 hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset sm:px-5"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">
                                        {item.subject} · {item.classroom}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {item.students === 0
                                            ? 'Belum ada siswa aktif di kelas ini'
                                            : item.missing === 0
                                              ? 'Nilai lengkap, siap dikirim'
                                              : `${item.missing} dari ${item.students} siswa belum punya nilai`}
                                    </span>
                                </span>
                                <ChevronRight
                                    className="size-4 text-muted-foreground"
                                    aria-hidden
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </DashboardPanel>
    );
}
