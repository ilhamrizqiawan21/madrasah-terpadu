import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Award,
    BookOpen,
    CalendarCheck,
    CalendarClock,
    FileText,
    GraduationCap,
    Star,
    X,
} from 'lucide-react';
import { useState } from 'react';
import ExamDashboardController from '@/actions/App/Http/Controllers/Exam/ExamDashboardController';
import StudentAssignmentController from '@/actions/App/Http/Controllers/Student/AssignmentController';
import StudentAttendanceController from '@/actions/App/Http/Controllers/Student/AttendanceController';
import StudentHomeController from '@/actions/App/Http/Controllers/Student/HomeController';
import StudentMemorizationController from '@/actions/App/Http/Controllers/Student/MemorizationController';
import StudentPointController from '@/actions/App/Http/Controllers/Student/PointController';
import StudentScheduleController from '@/actions/App/Http/Controllers/Student/ScheduleController';
import type { StudentRemedialItem } from '@/components/app/remedial-card';
import { RemedialCard } from '@/components/app/remedial-card';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import StudentLayout, {
    type StudentFeatureFlags,
    type StudentLayoutStudent,
} from '@/layouts/student-layout';
import { formatDate, formatTime } from '@/lib/format';

type ScheduleItem = {
    id: number;
    period: string;
    starts_at: string;
    ends_at: string;
    subject: string;
    teacher: string;
    room: string | null;
};

type AssignmentItem = {
    id: number;
    title: string;
    subject: string;
    due_at: string;
    submitted: boolean;
    score: number | null;
};

type ExamItem = {
    id: number;
    title: string;
    subject: string;
    closes_at: string;
};

type ExamResultItem = {
    id: number;
    title: string;
    subject: string;
    score: number | null;
};

type ReportCardItem = {
    id: number;
    academic_year: string;
    semester: string;
    published_at: string | null;
};

type Props = {
    student: StudentLayoutStudent | null;
    todaySchedule: ScheduleItem[];
    assignments: AssignmentItem[];
    openExams: ExamItem[];
    examResults: ExamResultItem[];
    reportCards: ReportCardItem[];
    remedials?: StudentRemedialItem[];
    points?: { merit: number; violation: number } | null;
    welcome: { classroom: string | null; converted_at: string | null } | null;
};

const defaultStudentFeatures: StudentFeatureFlags = {
    lesson_schedule: true,
    behavior: true,
    quran: true,
    attendance: true,
};

export default function StudentHome({
    student,
    todaySchedule,
    assignments,
    openExams,
    examResults,
    reportCards,
    remedials = [],
    points = null,
    welcome,
}: Props) {
    const [dismissingWelcome, setDismissingWelcome] = useState(false);
    const studentFeatures =
        usePage<{ studentFeatures?: StudentFeatureFlags }>().props
            .studentFeatures ?? defaultStudentFeatures;
    const showMemorization = studentFeatures.quran;
    const showAttendance = studentFeatures.attendance;
    const hasDailyContent =
        openExams.length > 0 ||
        todaySchedule.length > 0 ||
        assignments.length > 0;
    const hasShortcuts = showMemorization || showAttendance;
    const hasAdditionalContent =
        examResults.length > 0 ||
        remedials.length > 0 ||
        reportCards.length > 0;

    if (!student) {
        return (
            <>
                <Head title="Beranda siswa" />
                <EmptyPanel text="Belum ada data siswa yang terhubung dengan akun ini." />
            </>
        );
    }

    const dismissWelcome = (): void => {
        setDismissingWelcome(true);
        router.post(
            StudentHomeController.dismissWelcome.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setDismissingWelcome(false),
            },
        );
    };

    return (
        <>
            <Head title="Beranda siswa" />

            <div className="space-y-4">
                {welcome ? (
                    <section className="rounded-xl border border-primary/40 bg-primary/5 p-4">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">
                                    Selamat, kamu resmi menjadi siswa
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {welcome.classroom
                                        ? 'Kamu terdaftar di kelas ' +
                                          welcome.classroom +
                                          '. Jadwal dan tugas akan muncul di sini.'
                                        : 'Jadwal dan tugas akan muncul di sini setelah kelas ditetapkan.'}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Tutup sapaan"
                                disabled={dismissingWelcome}
                                onClick={dismissWelcome}
                            >
                                <X className="size-4" />
                            </Button>
                        </div>
                    </section>
                ) : null}

                <div className="grid gap-4 lg:grid-cols-2">
                    <div className="contents lg:block lg:space-y-4">
                        <section
                            data-test="student-identity-card"
                            className="order-1 flex items-center gap-3 rounded-xl border border-border bg-card p-4 shadow-xs"
                        >
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary/10 text-lg font-semibold text-primary">
                                {student.name
                                    .split(' ')
                                    .slice(0, 2)
                                    .map((part) => part[0])
                                    .join('')}
                            </div>
                            <div className="min-w-0">
                                <h2 className="truncate text-base font-semibold">
                                    {student.name}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    NIS {student.nis}
                                    {student.classroom
                                        ? ' · Kelas ' + student.classroom
                                        : ''}
                                </p>
                            </div>
                        </section>

                        {points ? (
                            <div className="order-5">
                                <Section icon={Star} title="Poin saya">
                                    <div className="grid grid-cols-2 gap-3">
                                        <Metric
                                            label="Poin kebaikan"
                                            value={points.merit}
                                            tone="text-primary"
                                        />
                                        <Metric
                                            label="Poin pelanggaran"
                                            value={points.violation}
                                            tone="text-destructive"
                                        />
                                    </div>
                                    <MoreLink
                                        href={StudentPointController.url()}
                                        label="Lihat perkembangan poin"
                                    />
                                </Section>
                            </div>
                        ) : null}

                        {hasShortcuts ? (
                            <div className="order-6 grid grid-cols-2 gap-4">
                                {showMemorization ? (
                                    <Shortcut
                                        href={StudentMemorizationController.url()}
                                        icon={BookOpen}
                                        title="Hafalan"
                                        description="Baca progres setoran"
                                    />
                                ) : null}
                                {showAttendance ? (
                                    <Shortcut
                                        href={StudentAttendanceController.url()}
                                        icon={CalendarCheck}
                                        title="Presensi"
                                        description="Lihat catatan masuk"
                                    />
                                ) : null}
                            </div>
                        ) : null}
                    </div>

                    <div className="contents lg:block lg:space-y-4">
                        {!hasDailyContent ? (
                            <section
                                data-test="student-daily-empty"
                                className="order-2 rounded-xl border border-border bg-card p-4 shadow-xs"
                            >
                                <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                                    <CalendarClock className="size-4 text-primary" />
                                    Hari ini
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    Belum ada jadwal pelajaran. Jadwal tampil
                                    setelah sekolah menyusunnya.
                                </p>
                            </section>
                        ) : (
                            <>
                                {openExams.length > 0 ? (
                                    <div className="order-2">
                                        <Section
                                            icon={GraduationCap}
                                            title="Ujian online dibuka"
                                        >
                                            <ul className="divide-y divide-border text-sm">
                                                {openExams.map((exam) => (
                                                    <li
                                                        key={exam.id}
                                                        className="flex items-center justify-between gap-3 py-2"
                                                    >
                                                        <div className="min-w-0">
                                                            <p className="truncate font-medium">
                                                                {exam.title}
                                                            </p>
                                                            <p className="truncate text-xs text-muted-foreground">
                                                                {exam.subject} ·
                                                                sampai{' '}
                                                                {formatTime(
                                                                    exam.closes_at,
                                                                )}
                                                            </p>
                                                        </div>
                                                        <Button
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <a
                                                                href={ExamDashboardController.url()}
                                                            >
                                                                Mulai
                                                            </a>
                                                        </Button>
                                                    </li>
                                                ))}
                                            </ul>
                                        </Section>
                                    </div>
                                ) : null}

                                {todaySchedule.length > 0 ? (
                                    <div className="order-3">
                                        <Section
                                            icon={CalendarClock}
                                            title="Jadwal hari ini"
                                        >
                                            <ul className="divide-y divide-border text-sm">
                                                {todaySchedule.map((item) => (
                                                    <li
                                                        key={item.id}
                                                        className="flex items-start justify-between gap-3 py-2"
                                                    >
                                                        <div className="min-w-0">
                                                            <p className="truncate font-medium">
                                                                {item.subject}
                                                            </p>
                                                            <p className="truncate text-xs text-muted-foreground">
                                                                {item.teacher}
                                                                {item.room
                                                                    ? ' · ' +
                                                                      item.room
                                                                    : ''}
                                                            </p>
                                                        </div>
                                                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                                            {item.starts_at.replace(
                                                                ':',
                                                                '.',
                                                            )}
                                                            –
                                                            {item.ends_at.replace(
                                                                ':',
                                                                '.',
                                                            )}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                            <MoreLink
                                                href={StudentScheduleController.url()}
                                                label="Lihat jadwal mingguan"
                                            />
                                        </Section>
                                    </div>
                                ) : null}

                                {assignments.length > 0 ? (
                                    <div className="order-4">
                                        <Section
                                            icon={BookOpen}
                                            title="Tugas mendekati tenggat"
                                        >
                                            <ul className="divide-y divide-border text-sm">
                                                {assignments.map((item) => (
                                                    <li
                                                        key={item.id}
                                                        className="flex items-start justify-between gap-3 py-2"
                                                    >
                                                        <div className="min-w-0">
                                                            <p className="truncate font-medium">
                                                                {item.title}
                                                            </p>
                                                            <p className="truncate text-xs text-muted-foreground">
                                                                {item.subject} ·{' '}
                                                                {formatDate(
                                                                    item.due_at,
                                                                )}
                                                            </p>
                                                        </div>
                                                        {item.score !== null ? (
                                                            <StatusBadge variant="success">
                                                                Nilai{' '}
                                                                {item.score}
                                                            </StatusBadge>
                                                        ) : item.submitted ? (
                                                            <StatusBadge variant="default">
                                                                Terkumpul
                                                            </StatusBadge>
                                                        ) : (
                                                            <StatusBadge variant="attention">
                                                                Belum
                                                            </StatusBadge>
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                            <MoreLink
                                                href={StudentAssignmentController.index.url()}
                                                label="Lihat semua tugas"
                                            />
                                        </Section>
                                    </div>
                                ) : null}
                            </>
                        )}
                    </div>
                </div>

                {hasAdditionalContent ? (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {examResults.length > 0 ? (
                            <Section icon={Award} title="Nilai ujian CBT">
                                <ul className="divide-y divide-border text-sm">
                                    {examResults.map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex items-center justify-between gap-3 py-2"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {item.title}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {item.subject}
                                                </p>
                                            </div>
                                            <span className="shrink-0 font-semibold tabular-nums">
                                                {item.score ?? '—'}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        ) : null}

                        <RemedialCard items={remedials} />

                        {reportCards.length > 0 ? (
                            <Section icon={FileText} title="Rapor terbit">
                                <ul className="divide-y divide-border text-sm">
                                    {reportCards.map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex items-center justify-between gap-3 py-2"
                                        >
                                            <span>
                                                {item.academic_year} ·{' '}
                                                {item.semester}
                                            </span>
                                            <StatusBadge variant="success">
                                                Terbit
                                            </StatusBadge>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        ) : null}
                    </div>
                ) : null}
            </div>
        </>
    );
}

function Section({
    icon: Icon,
    title,
    children,
}: {
    icon: React.ComponentType<{ className?: string }>;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
            <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                <Icon className="size-4 text-primary" />
                {title}
            </h3>
            {children}
        </section>
    );
}

function MoreLink({ href, label }: { href: string; label: string }) {
    return (
        <div className="mt-3 border-t border-border pt-2">
            <Link
                className="text-sm font-medium text-primary hover:underline"
                href={href}
            >
                {label}
            </Link>
        </div>
    );
}

function Metric({
    label,
    value,
    tone,
}: {
    label: string;
    value: number;
    tone: string;
}) {
    return (
        <div>
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className={'mt-1 text-2xl font-semibold tabular-nums ' + tone}>
                {value}
            </p>
        </div>
    );
}

function Shortcut({
    href,
    icon: Icon,
    title,
    description,
}: {
    href: string;
    icon: React.ComponentType<{ className?: string }>;
    title: string;
    description: string;
}) {
    return (
        <Link
            href={href}
            className="rounded-xl border border-border bg-card p-4 shadow-xs transition-colors hover:border-primary/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <Icon className="size-5 text-primary" />
            <p className="mt-3 text-sm font-semibold">{title}</p>
            <p className="mt-1 text-xs text-muted-foreground">{description}</p>
        </Link>
    );
}

function EmptyPanel({ text }: { text: string }) {
    return (
        <section className="rounded-xl border border-border bg-card p-6 text-center text-sm text-muted-foreground">
            {text}
        </section>
    );
}

StudentHome.layout = (page: React.ReactNode) => (
    <StudentLayout>{page}</StudentLayout>
);
