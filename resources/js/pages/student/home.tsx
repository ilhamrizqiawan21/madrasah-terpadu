import { Head, Link, router } from '@inertiajs/react';
import {
    Award,
    BookOpen,
    CalendarClock,
    FileText,
    LogOut,
    Star,
} from 'lucide-react';
import StudentPointController from '@/actions/App/Http/Controllers/Student/PointController';
import StudentAssignmentController from '@/actions/App/Http/Controllers/Student/AssignmentController';
import { StatusBadge } from '@/components/app/status-badge';
import type { StudentRemedialItem } from '@/components/app/remedial-card';
import { RemedialCard } from '@/components/app/remedial-card';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { formatDate, formatRupiah } from '@/lib/format';
import { logout } from '@/routes';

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
    name: string;
    student: { nis: string; unit: string; classroom: string | null } | null;
    applicant: {
        registration_number: string;
        wave: string;
        unit: string;
        form_fee: number;
        paid: boolean;
        decision: string;
        converted: boolean;
    } | null;
    todaySchedule: ScheduleItem[];
    assignments: AssignmentItem[];
    examResults: ExamResultItem[];
    reportCards: ReportCardItem[];
    remedials?: StudentRemedialItem[];
    points?: { merit: number; violation: number } | null;
};

function Row({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex items-center justify-between gap-4 py-2 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right font-medium">{children}</dd>
        </div>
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
        <section className="rounded-lg border border-border bg-card p-3">
            <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                <Icon className="size-4 text-primary" />
                {title}
            </h3>
            {children}
        </section>
    );
}

export default function StudentHome({
    name,
    student,
    applicant,
    todaySchedule,
    assignments,
    examResults,
    reportCards,
    remedials = [],
    points = null,
}: Props) {
    return (
        <>
            <Head title="Beranda siswa" />
            <div className="flex flex-col gap-4">
                <div>
                    <p className="text-sm text-muted-foreground">
                        Selamat datang,
                    </p>
                    <h2 className="text-lg font-semibold">{name}</h2>
                </div>

                {student ? (
                    <dl className="divide-y divide-border">
                        <Row label="NIS">{student.nis}</Row>
                        <Row label="Unit">{student.unit}</Row>
                        <Row label="Kelas">
                            {student.classroom ?? 'Belum ditempatkan'}
                        </Row>
                    </dl>
                ) : null}

                {applicant && !student ? (
                    <dl className="divide-y divide-border">
                        <Row label="Nomor pendaftaran">
                            {applicant.registration_number}
                        </Row>
                        <Row label="Gelombang">{applicant.wave}</Row>
                        <Row label="Biaya formulir">
                            {applicant.paid ? (
                                <StatusBadge variant="success">
                                    Lunas
                                </StatusBadge>
                            ) : (
                                <span>
                                    <StatusBadge variant="attention">
                                        Belum bayar
                                    </StatusBadge>{' '}
                                    <span className="tabular-nums">
                                        {formatRupiah(applicant.form_fee)}
                                    </span>
                                </span>
                            )}
                        </Row>
                        <Row label="Hasil seleksi">{applicant.decision}</Row>
                    </dl>
                ) : null}

                {!student && !applicant ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada data yang terhubung dengan akun ini.
                    </p>
                ) : null}

                {points ? (
                    <Section icon={Star} title="Poin saya">
                        <div className="grid grid-cols-2 gap-2 text-sm">
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Kebaikan & prestasi
                                </p>
                                <p className="text-xl font-semibold text-primary tabular-nums">
                                    {points.merit}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Pelanggaran
                                </p>
                                <p className="text-xl font-semibold text-destructive tabular-nums">
                                    {points.violation}
                                </p>
                            </div>
                        </div>
                        <div className="mt-3 border-t border-border pt-2">
                            <Button
                                size="sm"
                                variant="outline"
                                className="w-full"
                                asChild
                            >
                                <Link href={StudentPointController.url()}>
                                    Lihat perkembangan &amp; tukar poin
                                </Link>
                            </Button>
                        </div>
                    </Section>
                ) : null}

                {todaySchedule.length > 0 ? (
                    <Section icon={CalendarClock} title="Jadwal hari ini">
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
                                            {item.room ? ` · ${item.room}` : ''}
                                        </p>
                                    </div>
                                    <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                        {item.starts_at.replace(':', '.')}–
                                        {item.ends_at.replace(':', '.')}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Section>
                ) : null}

                {assignments.length > 0 ? (
                    <Section icon={BookOpen} title="Tugas terbaru">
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
                                            {item.subject} · Tenggat{' '}
                                            {formatDate(item.due_at)}
                                        </p>
                                    </div>
                                    <div className="shrink-0">
                                        {item.score !== null ? (
                                            <StatusBadge variant="success">
                                                Nilai {item.score}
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
                                    </div>
                                </li>
                            ))}
                        </ul>
                        <div className="mt-3 border-t border-border pt-2">
                            <Button
                                size="sm"
                                variant="outline"
                                className="w-full"
                                asChild
                            >
                                <Link
                                    href={StudentAssignmentController.index.url()}
                                >
                                    Lihat &amp; kumpulkan tugas
                                </Link>
                            </Button>
                        </div>
                    </Section>
                ) : null}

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
                                        {item.academic_year} · {item.semester}
                                    </span>
                                    <StatusBadge variant="success">
                                        Terbit
                                    </StatusBadge>
                                </li>
                            ))}
                        </ul>
                    </Section>
                ) : null}

                <Button
                    variant="outline"
                    onClick={() => router.post(logout.url())}
                >
                    <LogOut /> Keluar
                </Button>
            </div>
        </>
    );
}

StudentHome.layout = (page: React.ReactNode) => (
    <AuthLayout
        title="Beranda siswa"
        description="Status pendaftaran, jadwal, tugas, dan nilai siswa"
    >
        {page}
    </AuthLayout>
);
