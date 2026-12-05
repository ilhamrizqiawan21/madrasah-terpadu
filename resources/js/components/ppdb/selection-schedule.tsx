import { Link, router, usePage } from '@inertiajs/react';
import { CalendarClock, Lock } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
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

const WITA = 'Asia/Makassar';

export function formatWitaRange(startsAt: string, endsAt: string): string {
    const start = new Date(startsAt);
    const end = new Date(endsAt);
    const dateStr = new Intl.DateTimeFormat('id-ID', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: WITA,
    }).format(start);
    const time = (d: Date): string =>
        new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
            timeZone: WITA,
        }).format(d);

    return `${dateStr} · ${time(start)}–${time(end)} WITA`;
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
    const [bookingId, setBookingId] = useState<string | null>(null);
    const [posted, setPosted] = useState(false);
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    // Galat hanya untuk blok yang baru dikirim (kartu wali bisa lebih dari satu).
    const sessionError = posted
        ? (errors?.session ?? errors?.date ?? errors?.time ?? errors?.applicant)
        : undefined;

    const book = (date: string, slot: SelectionSessionOption): void => {
        setBookingId(slot.starts_at);
        setPosted(true);
        router.post(
            bookUrl,
            { date, time: slot.time },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Jadwal seleksi tersimpan.'),
                onFinish: () => setBookingId(null),
            },
        );
    };

    const current = selection.current_session;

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
                <h3 className="flex items-center gap-2 text-sm font-semibold">
                    <CalendarClock className="size-4 text-primary" />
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
                    <div className="flex items-start gap-2">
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
                <div className="space-y-3">
                    {current ? (
                        <div className="rounded-md border border-primary/30 bg-primary/5 p-3">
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
                    ) : null}

                    {sessionError ? (
                        <p
                            role="alert"
                            className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                        >
                            {sessionError}
                        </p>
                    ) : null}

                    {selection.booking_open ? (
                        <ul className="divide-y divide-border rounded-md border border-border">
                            {selection.days.flatMap(({ date, slots }) =>
                                slots.map((slot) => (
                                    <li
                                        key={slot.starts_at}
                                        className="flex items-center justify-between gap-3 p-2.5 text-xs"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium text-foreground">
                                                {formatWitaRange(
                                                    slot.starts_at,
                                                    slot.ends_at,
                                                )}
                                            </p>
                                            <p className="text-muted-foreground tabular-nums">
                                                {slot.bookable
                                                    ? `Sisa ${slot.remaining} dari ${slot.capacity} kursi`
                                                    : slot.status === 'full'
                                                      ? 'Kuota penuh'
                                                      : 'Tidak tersedia'}
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            className="min-h-11"
                                            aria-label={`Pilih jadwal ${formatWitaRange(slot.starts_at, slot.ends_at)}`}
                                            disabled={
                                                !slot.bookable ||
                                                bookingId !== null
                                            }
                                            onClick={() => book(date, slot)}
                                        >
                                            {bookingId === slot.starts_at ? (
                                                <Spinner />
                                            ) : null}
                                            Pilih
                                        </Button>
                                    </li>
                                )),
                            )}
                        </ul>
                    ) : selection.finished ? null : (
                        <p className="text-xs text-muted-foreground">
                            {selection.locked
                                ? 'Hubungi panitia untuk mengganti jadwal.'
                                : 'Hubungi panitia untuk penjadwalan.'}{' '}
                            {selection.contact}
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
