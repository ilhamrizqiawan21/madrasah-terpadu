import { Head, Link } from '@inertiajs/react';
import {
    BookOpenCheck,
    CalendarCheck2,
    ChevronRight,
    Clock,
    HeartHandshake,
    Sparkles,
} from 'lucide-react';
import { type ReactNode, useState } from 'react';
import AttendanceController from '@/actions/App/Http/Controllers/Guardian/AttendanceController';
import BehaviorController from '@/actions/App/Http/Controllers/Guardian/BehaviorController';
import HabitController from '@/actions/App/Http/Controllers/Guardian/HabitController';
import MemorizationController from '@/actions/App/Http/Controllers/Guardian/MemorizationController';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import {
    StatusBadge,
    type StatusBadgeVariant,
} from '@/components/app/status-badge';
import type { GuardianPpdbOverviewItem } from '@/components/guardian/ppdb-overview';
import { GuardianPpdbTimeline } from '@/components/guardian/ppdb-overview';
import GuardianLayout from '@/layouts/guardian-layout';
import { cn } from '@/lib/utils';

type AttendanceItem = {
    id: number;
    date: string;
    status: string;
    status_label: string;
    tone: 'success' | 'warning' | 'danger';
    checked_in_at: string | null;
    checked_out_at: string | null;
};

type BehaviorItem = {
    id: number;
    date: string;
    title: string;
    category: string;
    category_label: string;
    points: number;
    note: string | null;
};

type HabitItem = {
    id: number;
    date: string;
    name: string;
    aspect_label: string;
    done: boolean;
    verification: string;
    note: string | null;
};

type QuranItem = {
    id: number;
    date: string;
    kind: string;
    type: string;
    summary: string;
    final_score: number | null;
    predicate: string | null;
    passed: boolean | null;
};

type HistoryData = {
    student: { id: number; name: string };
    attendance: AttendanceItem[] | null;
    behavior: BehaviorItem[] | null;
    habits: HabitItem[] | null;
    quran: QuranItem[] | null;
};

type FilterKey = 'all' | 'attendance' | 'behavior' | 'habits' | 'quran';

const ATTENDANCE_TONE: Record<AttendanceItem['tone'], StatusBadgeVariant> = {
    success: 'success',
    warning: 'warning',
    danger: 'destructive',
};

const HABIT_VERIFICATION_LABEL: Record<
    string,
    { label: string; variant: StatusBadgeVariant }
> = {
    verified: { label: 'Terverifikasi', variant: 'success' },
    rejected: { label: 'Ditolak', variant: 'destructive' },
    pending: { label: 'Menunggu', variant: 'muted' },
};

function HistorySection({
    icon: Icon,
    title,
    href,
    children,
}: {
    icon: typeof CalendarCheck2;
    title: string;
    href: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-2">
            <div className="flex items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                    <Icon className="size-4 text-primary" aria-hidden />
                    {title}
                </h2>
                <Link
                    href={href}
                    className="inline-flex items-center gap-0.5 text-xs font-medium text-primary hover:underline"
                >
                    Lihat semua
                    <ChevronRight className="size-3.5" aria-hidden />
                </Link>
            </div>
            <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                {children}
            </ul>
        </section>
    );
}

export default function GuardianHistory({
    history,
    ppdb = [],
}: {
    history: HistoryData | null;
    ppdb?: GuardianPpdbOverviewItem[];
}) {
    const [filter, setFilter] = useState<FilterKey>('all');

    if (!history && ppdb.length > 0) {
        return (
            <GuardianLayout title="Riwayat">
                <Head title="Riwayat" />
                <div className="space-y-5">
                    <GuardianPpdbTimeline items={ppdb} />
                </div>
            </GuardianLayout>
        );
    }

    if (!history) {
        return (
            <GuardianLayout title="Riwayat">
                <Head title="Riwayat" />
                <EmptyState
                    icon={Clock}
                    title="Belum ada riwayat"
                    description="Riwayat presensi, catatan perilaku, pembiasaan, dan setoran hafalan anak akan tampil di sini."
                />
            </GuardianLayout>
        );
    }

    const { student, attendance, behavior, habits, quran } = history;

    const filterOptions: { key: FilterKey; label: string; enabled: boolean }[] =
        [
            { key: 'all', label: 'Semua', enabled: true },
            {
                key: 'attendance',
                label: 'Presensi',
                enabled: attendance !== null,
            },
            { key: 'behavior', label: 'Perilaku', enabled: behavior !== null },
            { key: 'habits', label: 'Pembiasaan', enabled: habits !== null },
            { key: 'quran', label: 'Hafalan', enabled: quran !== null },
        ];

    const showAttendance =
        attendance !== null &&
        attendance.length > 0 &&
        (filter === 'all' || filter === 'attendance');
    const showBehavior =
        behavior !== null &&
        behavior.length > 0 &&
        (filter === 'all' || filter === 'behavior');
    const showHabits =
        habits !== null &&
        habits.length > 0 &&
        (filter === 'all' || filter === 'habits');
    const showQuran =
        quran !== null &&
        quran.length > 0 &&
        (filter === 'all' || filter === 'quran');

    const hasAnyVisible =
        showAttendance || showBehavior || showHabits || showQuran;

    return (
        <GuardianLayout title="Riwayat">
            <Head title={`Riwayat — ${student.name}`} />

            <div className="space-y-5">
                {ppdb.length > 0 ? <GuardianPpdbTimeline items={ppdb} /> : null}
                <div>
                    <h1 className="text-lg font-semibold tracking-tight">
                        Riwayat aktivitas
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {student.name}
                    </p>
                </div>

                <div
                    role="tablist"
                    aria-label="Filter jenis riwayat"
                    className="flex gap-1.5 overflow-x-auto pb-1"
                >
                    {filterOptions
                        .filter((opt) => opt.enabled)
                        .map((opt) => {
                            const active = filter === opt.key;
                            return (
                                <button
                                    key={opt.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => setFilter(opt.key)}
                                    className={cn(
                                        'shrink-0 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors',
                                        active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {opt.label}
                                </button>
                            );
                        })}
                </div>

                {!hasAnyVisible && (
                    <EmptyState
                        icon={Clock}
                        title="Belum ada riwayat"
                        description="Riwayat presensi, catatan perilaku, pembiasaan, dan setoran hafalan anak akan tampil di sini."
                    />
                )}

                {showAttendance && (
                    <HistorySection
                        icon={CalendarCheck2}
                        title="Presensi terakhir"
                        href={AttendanceController.index.url(student.id)}
                    >
                        {attendance.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium text-foreground">
                                        <DateText value={item.date} />
                                    </p>
                                    {(item.checked_in_at ||
                                        item.checked_out_at) && (
                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            {item.checked_in_at
                                                ? `Masuk ${item.checked_in_at}`
                                                : ''}
                                            {item.checked_in_at &&
                                            item.checked_out_at
                                                ? ' · '
                                                : ''}
                                            {item.checked_out_at
                                                ? `Pulang ${item.checked_out_at}`
                                                : ''}
                                        </p>
                                    )}
                                </div>
                                <StatusBadge
                                    variant={ATTENDANCE_TONE[item.tone]}
                                >
                                    {item.status_label}
                                </StatusBadge>
                            </li>
                        ))}
                    </HistorySection>
                )}

                {showBehavior && (
                    <HistorySection
                        icon={HeartHandshake}
                        title="Catatan perilaku"
                        href={BehaviorController.index.url(student.id)}
                    >
                        {behavior.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-start justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <div className="min-w-0 space-y-0.5">
                                    <p className="font-medium text-foreground">
                                        {item.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        <DateText value={item.date} /> ·{' '}
                                        {item.category_label}
                                    </p>
                                    {item.note && (
                                        <p className="text-xs text-muted-foreground">
                                            {item.note}
                                        </p>
                                    )}
                                </div>
                                <StatusBadge
                                    variant={
                                        item.points < 0
                                            ? 'destructive'
                                            : 'success'
                                    }
                                >
                                    {item.points > 0
                                        ? `+${item.points}`
                                        : item.points}{' '}
                                    poin
                                </StatusBadge>
                            </li>
                        ))}
                    </HistorySection>
                )}

                {showHabits && (
                    <HistorySection
                        icon={Sparkles}
                        title="Pembiasaan (Mutabaah)"
                        href={HabitController.index.url(student.id)}
                    >
                        {habits.map((item) => {
                            const ver = HABIT_VERIFICATION_LABEL[
                                item.verification
                            ] ?? {
                                label: item.verification,
                                variant: 'muted' as StatusBadgeVariant,
                            };

                            return (
                                <li
                                    key={item.id}
                                    className="flex items-start justify-between gap-3 px-4 py-3 text-sm"
                                >
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="font-medium text-foreground">
                                            {item.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <DateText value={item.date} /> ·{' '}
                                            {item.aspect_label}
                                            {!item.done &&
                                                ' · Belum dikerjakan'}
                                        </p>
                                    </div>
                                    <StatusBadge variant={ver.variant}>
                                        {ver.label}
                                    </StatusBadge>
                                </li>
                            );
                        })}
                    </HistorySection>
                )}

                {showQuran && (
                    <HistorySection
                        icon={BookOpenCheck}
                        title="Setoran hafalan"
                        href={MemorizationController.url(student.id)}
                    >
                        {quran.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-start justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <div className="min-w-0 space-y-0.5">
                                    <p className="font-medium text-foreground">
                                        {item.summary}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        <DateText value={item.date} /> ·{' '}
                                        {item.type === 'ziyadah'
                                            ? 'Ziyadah'
                                            : item.type === 'murojaah'
                                              ? 'Murojaah'
                                              : item.type}
                                        {item.final_score !== null &&
                                            ` · Nilai ${item.final_score}`}
                                    </p>
                                </div>
                                {item.passed !== null && (
                                    <StatusBadge
                                        variant={
                                            item.passed ? 'success' : 'warning'
                                        }
                                    >
                                        {item.predicate ??
                                            (item.passed
                                                ? 'Lulus'
                                                : 'Perlu ulang')}
                                    </StatusBadge>
                                )}
                            </li>
                        ))}
                    </HistorySection>
                )}
            </div>
        </GuardianLayout>
    );
}
