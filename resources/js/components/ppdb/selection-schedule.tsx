import { Link, router, usePage, usePoll } from '@inertiajs/react';
import { CalendarClock, Lock } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

export type SelectionSessionOption = {
    time: string;
    starts_at: string;
    ends_at: string;
    capacity: number;
    booked_count: number;
    remaining: number;
    status: 'available' | 'partial' | 'full';
    bookable: boolean;
};

/** Payload `PpdbPortalService::selectionBooking` (portal pendaftar dan portal wali). */
export type SelectionPayload = {
    flow: string;
    locked: boolean;
    contact: string | null;
    booking_open: boolean;
    finished: boolean;
    form_paid: boolean;
    disqualified_at: string | null;
    disqualification_reason: string | null;
    attendance: string;
    attendance_label: string;
    current_session: { id: number; starts_at: string; ends_at: string } | null;
    days: { date: string; slots: SelectionSessionOption[] }[];
};

type SelectionDay = SelectionPayload['days'][number];

const WITA = 'Asia/Makassar';
const POLL_INTERVAL_MS = 30_000;

export function formatWitaRange(startsAt: string, endsAt: string): string {
    const start = new Date(startsAt);
    const dateStr = new Intl.DateTimeFormat('id-ID', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: WITA,
    }).format(start);
    return `${dateStr} · ${formatWitaTimeRange(startsAt, endsAt)}`;
}

function formatWitaTimeRange(startsAt: string, endsAt: string): string {
    const time = new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: WITA,
    });

    return `${time.format(new Date(startsAt))}–${time.format(new Date(endsAt))} WITA`;
}

function formatInterviewDate(
    date: string,
    options: Intl.DateTimeFormatOptions,
): string {
    return new Intl.DateTimeFormat('id-ID', {
        ...options,
        timeZone: WITA,
    }).format(new Date(`${date}T00:00:00+08:00`));
}

function formatFullDate(date: string): string {
    return formatInterviewDate(date, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function formatSlotTime(time: string): string {
    return `${time.slice(0, 5).replace(':', '.')} WITA`;
}

function canChooseDay(day: SelectionDay): boolean {
    return day.slots.some((slot) => slot.bookable && slot.status !== 'full');
}

function daySummary(day: SelectionDay): string {
    const remaining = day.slots
        .filter((slot) => slot.bookable && slot.status !== 'full')
        .reduce((total, slot) => total + slot.remaining, 0);

    if (remaining > 0) {
        return `Sisa ${remaining} slot`;
    }

    const upcoming = day.slots.filter(
        (slot) => Date.parse(slot.starts_at) > Date.now(),
    );

    if (upcoming.length === 0) {
        return 'Tidak tersedia';
    }

    return upcoming.every((slot) => slot.status === 'full')
        ? 'Penuh'
        : 'Ditutup';
}

function slotStatus(slot: SelectionSessionOption): string {
    if (slot.status === 'full' || slot.remaining === 0) {
        return 'Penuh';
    }

    if (slot.status === 'partial' || slot.booked_count > 0) {
        return `Tersedia ${slot.remaining} slot · Sudah dipilih ${slot.booked_count} orang`;
    }

    return `Tersedia ${slot.remaining} slot`;
}

function ContactMessage({
    children,
    contact,
}: {
    children: string;
    contact: string | null;
}) {
    return (
        <div className="space-y-1 rounded-md border border-border bg-muted/40 p-3">
            <p className="text-xs font-medium text-foreground">{children}</p>
            {contact ? (
                <p className="text-xs break-words text-muted-foreground">
                    Kontak panitia: {contact}
                </p>
            ) : null}
        </div>
    );
}

export function SelectionSchedule({
    selection,
    bookUrl,
    billingHref,
    variant = 'card',
}: {
    selection: SelectionPayload;
    bookUrl: string;
    billingHref: string;
    /** `card` = panel mandiri (portal pendaftar); `inset` = bagian di dalam kartu wali. */
    variant?: 'card' | 'inset';
}) {
    const [preferredDate, setPreferredDate] = useState<string | null>(null);
    const opener = useRef<HTMLButtonElement | null>(null);
    const [candidate, setCandidate] = useState<{
        date: string;
        slot: SelectionSessionOption;
    } | null>(null);
    const [bookingId, setBookingId] = useState<string | null>(null);
    const [posted, setPosted] = useState(false);
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const { start, stop } = usePoll(POLL_INTERVAL_MS, {}, { autoStart: false });
    const current = selection.current_session;
    const choosingOpen =
        selection.booking_open && !selection.locked && current === null;

    // Poll only while this applicant can still choose and has no booking.
    useEffect(() => {
        if (!choosingOpen) {
            stop();
            return;
        }

        start();

        return () => stop();
    }, [choosingOpen, start, stop]);

    // Galat hanya untuk blok yang baru dikirim (kartu wali bisa lebih dari satu).
    const sessionError = posted
        ? (errors?.session ?? errors?.date ?? errors?.time ?? errors?.applicant)
        : undefined;
    const selectedDay =
        selection.days.find(
            (day) => day.date === preferredDate && canChooseDay(day),
        ) ??
        selection.days.find(canChooseDay) ??
        selection.days[0];

    const book = (): void => {
        if (!candidate) {
            return;
        }

        setBookingId(candidate.slot.starts_at);
        setPosted(true);
        setCandidate(null);
        router.post(
            bookUrl,
            { date: candidate.date, time: candidate.slot.time },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Jadwal seleksi tersimpan.'),
                onFinish: () => setBookingId(null),
            },
        );
    };

    return (
        <section
            aria-label="Jadwal tes dan wawancara"
            className={cn(
                variant === 'card'
                    ? 'rounded-lg border border-border bg-card p-4 shadow-xs'
                    : 'space-y-0',
            )}
        >
            <div className="mb-2 flex items-start justify-between gap-2">
                <h3 className="flex min-w-0 items-center gap-2 text-sm font-semibold">
                    <CalendarClock className="size-4 shrink-0 text-primary" />
                    Jadwal tes dan wawancara
                </h3>
                {selection.disqualified_at ? (
                    <StatusBadge variant="destructive">Gugur</StatusBadge>
                ) : current ? (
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
                    <StatusBadge variant="attention">Belum dipilih</StatusBadge>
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
                    <div className="flex min-w-0 items-start gap-2">
                        <Lock className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                        <p className="text-xs text-muted-foreground">
                            Jadwal bisa dipilih setelah biaya formulir lunas.
                        </p>
                    </div>
                    <Button
                        asChild
                        size="sm"
                        variant="outline"
                        className="shrink-0"
                    >
                        <Link href={billingHref}>Tagihan</Link>
                    </Button>
                </div>
            ) : (
                <Dialog
                    open={candidate !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setCandidate(null);
                        }
                    }}
                >
                    <div className="space-y-3">
                        {current ? (
                            <div className="space-y-2 rounded-md border border-primary/30 bg-primary/5 p-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        Jadwal terpilih
                                    </p>
                                    <p className="mt-0.5 text-sm font-medium">
                                        {formatWitaRange(
                                            current.starts_at,
                                            current.ends_at,
                                        )}
                                    </p>
                                </div>
                                {selection.locked ? (
                                    <ContactMessage contact={selection.contact}>
                                        Hubungi panitia untuk mengganti jadwal
                                    </ContactMessage>
                                ) : null}
                            </div>
                        ) : null}

                        {sessionError ? (
                            <p
                                role="alert"
                                className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                            >
                                {sessionError}
                            </p>
                        ) : null}

                        {choosingOpen ? (
                            <div className="space-y-4">
                                <div className="space-y-2">
                                    <div>
                                        <h4 className="text-sm font-semibold">
                                            Pilih hari
                                        </h4>
                                    </div>
                                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                                        {selection.days.map((day) => {
                                            const available = canChooseDay(day);
                                            const summary = daySummary(day);

                                            return (
                                                <Button
                                                    key={day.date}
                                                    type="button"
                                                    variant="outline"
                                                    disabled={!available}
                                                    aria-pressed={
                                                        selectedDay?.date ===
                                                        day.date
                                                    }
                                                    aria-label={`${formatFullDate(day.date)}. ${summary}`}
                                                    className={cn(
                                                        'h-auto min-h-14 min-w-0 flex-col items-start justify-center gap-0.5 px-2 py-2 text-left whitespace-normal disabled:bg-muted disabled:text-muted-foreground disabled:opacity-100',
                                                        selectedDay?.date ===
                                                            day.date &&
                                                            'border-primary bg-primary/10 hover:bg-primary/15',
                                                    )}
                                                    onClick={() =>
                                                        setPreferredDate(
                                                            day.date,
                                                        )
                                                    }
                                                >
                                                    <span className="w-full text-xs leading-4 font-medium break-words">
                                                        {formatInterviewDate(
                                                            day.date,
                                                            { weekday: 'long' },
                                                        )}
                                                    </span>
                                                    <span className="w-full text-xs font-normal">
                                                        {formatInterviewDate(
                                                            day.date,
                                                            {
                                                                day: 'numeric',
                                                                month: 'short',
                                                            },
                                                        )}
                                                    </span>
                                                    <span className="w-full text-xs font-normal text-muted-foreground">
                                                        {summary}
                                                    </span>
                                                </Button>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <div>
                                        <h4 className="text-sm font-semibold">
                                            Pilih jam
                                        </h4>
                                        <p className="text-xs text-muted-foreground">
                                            {selectedDay
                                                ? formatFullDate(
                                                      selectedDay.date,
                                                  )
                                                : 'Hari belum tersedia'}
                                        </p>
                                    </div>
                                    {selectedDay ? (
                                        <ul className="grid min-w-0 grid-cols-1 gap-2 sm:grid-cols-2">
                                            {selectedDay.slots.map((slot) => {
                                                const unavailable =
                                                    !slot.bookable ||
                                                    slot.status === 'full';

                                                return (
                                                    <li
                                                        key={slot.starts_at}
                                                        className="flex min-w-0 items-center justify-between gap-3 rounded-md border border-border p-2.5"
                                                    >
                                                        <div className="min-w-0">
                                                            <p className="text-sm font-medium tabular-nums">
                                                                {formatSlotTime(
                                                                    slot.time,
                                                                )}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {slot.bookable
                                                                    ? slotStatus(
                                                                          slot,
                                                                      )
                                                                    : slot.status ===
                                                                        'full'
                                                                      ? 'Penuh'
                                                                      : 'Tidak tersedia'}
                                                            </p>
                                                        </div>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            className="min-h-11 shrink-0"
                                                            disabled={
                                                                unavailable ||
                                                                bookingId !==
                                                                    null
                                                            }
                                                            aria-haspopup="dialog"
                                                            aria-label={`Pilih jam ${formatSlotTime(slot.time)}`}
                                                            onClick={(
                                                                event,
                                                            ) => {
                                                                opener.current =
                                                                    event.currentTarget;
                                                                setCandidate({
                                                                    date: selectedDay.date,
                                                                    slot,
                                                                });
                                                            }}
                                                        >
                                                            {bookingId ===
                                                            slot.starts_at ? (
                                                                <Spinner />
                                                            ) : null}
                                                            Pilih
                                                        </Button>
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                    ) : (
                                        <p className="rounded-md border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                                            Jadwal tidak tersedia.
                                        </p>
                                    )}
                                </div>
                            </div>
                        ) : current ? null : selection.finished ? null : (
                            <ContactMessage contact={selection.contact}>
                                Silakan hubungi panitia untuk penjadwalan
                            </ContactMessage>
                        )}
                    </div>

                    <DialogContent
                        onCloseAutoFocus={(event) => {
                            if (opener.current?.isConnected) {
                                event.preventDefault();
                                opener.current.focus();
                            }
                            opener.current = null;
                        }}
                    >
                        <DialogHeader>
                            <DialogTitle>Konfirmasi jadwal</DialogTitle>
                            <DialogDescription>
                                Jadwal tidak dapat diganti sendiri setelah
                                disimpan
                            </DialogDescription>
                        </DialogHeader>
                        {candidate ? (
                            <div className="rounded-md border border-border bg-muted/40 p-3 text-sm">
                                <p className="font-medium">
                                    {formatFullDate(candidate.date)}
                                </p>
                                <p className="text-muted-foreground tabular-nums">
                                    {formatWitaTimeRange(
                                        candidate.slot.starts_at,
                                        candidate.slot.ends_at,
                                    )}
                                </p>
                            </div>
                        ) : null}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCandidate(null)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                disabled={bookingId !== null}
                                onClick={book}
                            >
                                {bookingId !== null ? <Spinner /> : null}
                                Simpan jadwal
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </section>
    );
}
