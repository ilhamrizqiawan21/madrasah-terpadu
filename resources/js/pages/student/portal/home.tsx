import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, CalendarClock, Check, Lock, Phone } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { PortalApplicantHeader } from '@/layouts/student-portal-layout';
import StudentPortalLayout from '@/layouts/student-portal-layout';
import { cn } from '@/lib/utils';

type ActionNeeded = {
    title: string;
    description: string;
    action_label: string;
    target: 'documents' | 'billing' | 'announcements';
};

type TimelineStep = {
    step: number;
    title: string;
    meta: string;
    state: 'done' | 'now' | 'upcoming';
};

type SelectionSessionOption = {
    id: number;
    starts_at: string;
    ends_at: string;
    capacity: number | null;
    booked_count: number;
    remaining: number;
    bookable: boolean;
};

type SelectionPayload = {
    flow: string;
    booking_deadline: string | null;
    booking_open: boolean;
    finished: boolean;
    form_paid: boolean;
    disqualified_at: string | null;
    disqualification_reason: string | null;
    attendance: string;
    attendance_label: string;
    current_session: { id: number; starts_at: string; ends_at: string } | null;
    available_sessions: SelectionSessionOption[];
};

type Props = {
    applicant: PortalApplicantHeader;
    summary: {
        action_needed: ActionNeeded | null;
        timeline: TimelineStep[];
        contact: string | null;
    };
    selection?: SelectionPayload | null;
};

function formatWitaRange(startsAt: string, endsAt: string): string {
    const start = new Date(startsAt);
    const end = new Date(endsAt);
    const dateStr = new Intl.DateTimeFormat('id-ID', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Makassar',
    }).format(start);
    const startTime = new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: 'Asia/Makassar',
    }).format(start);
    const endTime = new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: 'Asia/Makassar',
    }).format(end);

    return `${dateStr} · ${startTime}–${endTime} WITA`;
}

export default function StudentPortalHome({
    applicant,
    summary,
    selection = null,
}: Props) {
    const [bookingId, setBookingId] = useState<number | null>(null);
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const sessionError =
        errors?.selection_session_id ?? errors?.session ?? errors?.applicant;

    const handleBookSession = (sessionId: number): void => {
        setBookingId(sessionId);
        router.post(
            PpdbPortalController.bookSession.url(),
            { selection_session_id: sessionId },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Jadwal tersimpan.'),
                onFinish: () => setBookingId(null),
            },
        );
    };
    const actionHref = (target: ActionNeeded['target']): string => {
        if (target === 'documents') {
            return PpdbPortalController.documents.url();
        }
        if (target === 'billing') {
            return PpdbPortalController.billing.url();
        }

        return PpdbPortalController.announcements.url();
    };

    return (
        <StudentPortalLayout applicant={applicant}>
            <Head title="Beranda Pendaftaran" />

            <div className="space-y-4">
                <div>
                    <h2 className="text-lg font-semibold">{applicant.name}</h2>
                    <p className="text-sm text-muted-foreground">
                        {applicant.registration_number} · {applicant.unit}
                    </p>
                </div>

                {summary.action_needed ? (
                    <section
                        aria-label="Perlu tindakan"
                        className="space-y-3 rounded-lg border border-amber-500/40 bg-amber-500/10 p-4"
                    >
                        <div className="flex min-w-0 items-start gap-2.5">
                            <AlertCircle className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                            <div className="min-w-0">
                                <p className="text-sm font-semibold text-foreground">
                                    {summary.action_needed.title}
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    {summary.action_needed.description}
                                </p>
                            </div>
                        </div>
                        <Button asChild className="w-full">
                            <Link
                                href={actionHref(summary.action_needed.target)}
                            >
                                {summary.action_needed.action_label}
                            </Link>
                        </Button>
                    </section>
                ) : null}

                {selection ? (
                    <section
                        aria-label="Jadwal sesi seleksi"
                        className="rounded-lg border border-border bg-card p-4 shadow-xs"
                    >
                        <div className="mb-2 flex items-start justify-between gap-2">
                            <h3 className="flex items-center gap-2 text-sm font-semibold">
                                <CalendarClock className="size-4 text-primary" />
                                Jadwal tes dan wawancara
                            </h3>
                            {selection.disqualified_at ? (
                                <StatusBadge variant="destructive">
                                    Gugur
                                </StatusBadge>
                            ) : selection.current_session ? (
                                <StatusBadge
                                    variant={
                                        selection.attendance === 'present'
                                            ? 'success'
                                            : selection.attendance === 'absent'
                                              ? 'attention'
                                              : 'muted'
                                    }
                                >
                                    {selection.attendance_label}
                                </StatusBadge>
                            ) : (
                                <StatusBadge variant="attention">
                                    Belum dipilih
                                </StatusBadge>
                            )}
                        </div>

                        {selection.disqualified_at ? (
                            <p className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                                Pendaftaran dinyatakan gugur.{' '}
                                {selection.disqualification_reason ??
                                    'Silakan mendaftar kembali pada gelombang yang dibuka.'}
                            </p>
                        ) : !selection.form_paid ? (
                            <div className="flex items-start justify-between gap-3 rounded-md border border-border bg-muted/40 p-3">
                                <div className="flex items-start gap-2">
                                    <Lock className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                    <p className="text-xs text-muted-foreground">
                                        Jadwal bisa dipilih setelah biaya
                                        formulir lunas.
                                    </p>
                                </div>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    className="shrink-0"
                                >
                                    <Link
                                        href={PpdbPortalController.billing.url()}
                                    >
                                        Tagihan
                                    </Link>
                                </Button>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {selection.current_session ? (
                                    <div className="rounded-md border border-primary/30 bg-primary/5 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            Jadwal Anda
                                        </p>
                                        <p className="mt-0.5 text-sm font-medium">
                                            {formatWitaRange(
                                                selection.current_session
                                                    .starts_at,
                                                selection.current_session
                                                    .ends_at,
                                            )}
                                        </p>
                                    </div>
                                ) : null}

                                {sessionError ? (
                                    <p className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                                        {sessionError}
                                    </p>
                                ) : null}

                                {selection.booking_open ? (
                                    <div className="space-y-2">
                                        {selection.booking_deadline ? (
                                            <p className="text-xs text-muted-foreground">
                                                {selection.current_session
                                                    ? 'Bisa diganti sampai'
                                                    : 'Pilih paling lambat'}{' '}
                                                {new Intl.DateTimeFormat(
                                                    'id-ID',
                                                    {
                                                        dateStyle: 'medium',
                                                        timeStyle: 'short',
                                                        timeZone:
                                                            'Asia/Makassar',
                                                    },
                                                ).format(
                                                    new Date(
                                                        selection.booking_deadline,
                                                    ),
                                                )}{' '}
                                                WITA
                                            </p>
                                        ) : null}

                                        {selection.available_sessions.length ===
                                        0 ? (
                                            <p className="text-xs text-muted-foreground">
                                                Panitia belum membuka jadwal.
                                            </p>
                                        ) : (
                                            <ul className="divide-y divide-border rounded-md border border-border">
                                                {selection.available_sessions.map(
                                                    (ses) => {
                                                        const isSelected =
                                                            selection
                                                                .current_session
                                                                ?.id === ses.id;
                                                        return (
                                                            <li
                                                                key={ses.id}
                                                                className="flex items-center justify-between gap-3 p-2.5 text-xs"
                                                            >
                                                                <div className="min-w-0">
                                                                    <p className="font-medium text-foreground">
                                                                        {formatWitaRange(
                                                                            ses.starts_at,
                                                                            ses.ends_at,
                                                                        )}
                                                                    </p>
                                                                    <p className="text-muted-foreground tabular-nums">
                                                                        {ses.capacity ===
                                                                        null
                                                                            ? 'Kuota belum diatur'
                                                                            : `Sisa ${ses.remaining} dari ${ses.capacity} kursi`}
                                                                    </p>
                                                                </div>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant={
                                                                        isSelected
                                                                            ? 'secondary'
                                                                            : 'default'
                                                                    }
                                                                    disabled={
                                                                        isSelected ||
                                                                        !ses.bookable ||
                                                                        bookingId !==
                                                                            null
                                                                    }
                                                                    onClick={() =>
                                                                        handleBookSession(
                                                                            ses.id,
                                                                        )
                                                                    }
                                                                >
                                                                    {bookingId ===
                                                                    ses.id ? (
                                                                        <Spinner />
                                                                    ) : null}
                                                                    {isSelected
                                                                        ? 'Dipilih'
                                                                        : selection.current_session
                                                                          ? 'Ganti'
                                                                          : 'Pilih'}
                                                                </Button>
                                                            </li>
                                                        );
                                                    },
                                                )}
                                            </ul>
                                        )}
                                    </div>
                                ) : selection.finished ? null : (
                                    <p className="text-xs text-muted-foreground">
                                        Batas memilih jadwal sudah lewat.
                                        Hubungi panitia bila perlu pindah
                                        jadwal.
                                    </p>
                                )}
                            </div>
                        )}
                    </section>
                ) : null}

                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    <h3 className="mb-3 text-sm font-semibold">Tahapan</h3>
                    <ol className="space-y-3">
                        {summary.timeline.map((item) => (
                            <li
                                key={item.step}
                                className="flex items-start gap-3"
                            >
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums',
                                        item.state === 'done' &&
                                            'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
                                        item.state === 'now' &&
                                            'bg-primary text-primary-foreground',
                                        item.state === 'upcoming' &&
                                            'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {item.state === 'done' ? (
                                        <Check className="size-3.5" />
                                    ) : (
                                        item.step
                                    )}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p
                                        className={cn(
                                            'text-sm font-medium',
                                            item.state === 'upcoming' &&
                                                'text-muted-foreground',
                                        )}
                                    >
                                        {item.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.meta}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </section>

                {summary.contact ? (
                    <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <h3 className="mb-1 flex items-center gap-2 text-sm font-semibold">
                            <Phone className="size-4 text-primary" />
                            Narahubung panitia
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            {summary.contact}
                        </p>
                    </section>
                ) : null}
            </div>
        </StudentPortalLayout>
    );
}

StudentPortalHome.layout = (page: ReactNode) => page;
