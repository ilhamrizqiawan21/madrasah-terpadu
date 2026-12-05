import { Link, router, usePage, usePoll } from '@inertiajs/react';
import {
    CalendarClock,
    CalendarDays,
    Check,
    CircleCheck,
    Clock,
    Info,
    Lock,
} from 'lucide-react';
import { useEffect, useId, useState } from 'react';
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
    DialogTrigger,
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

function StepTitle({ step, children }: { step: number; children: string }) {
    return (
        <h4 className="flex items-center gap-2 text-sm font-semibold">
            <span
                aria-hidden
                className="grid size-5 shrink-0 place-items-center rounded-full bg-primary text-[0.7rem] font-semibold text-primary-foreground"
            >
                {step}
            </span>
            {children}
        </h4>
    );
}

/** Ketentuan dari klien; tampil saat memilih dan sesudah jadwal terkunci. */
function ScheduleRules({ contact }: { contact: string | null }) {
    return (
        <div className="rounded-md border border-primary/20 bg-primary/5 p-3">
            <p className="flex items-center gap-2 text-sm font-semibold text-primary">
                <Info aria-hidden className="size-4 shrink-0" />
                Ketentuan jadwal
            </p>
            <ul className="mt-1.5 list-disc space-y-1 pl-9 text-xs text-foreground/90">
                <li>
                    Jadwal wawancara hanya tersedia pada{' '}
                    <strong>hari kerja (Senin – Jumat)</strong>, di luar hari
                    libur sekolah.
                </li>
                <li>
                    Setelah jadwal dipilih dan disimpan,{' '}
                    <strong>tidak dapat diubah secara mandiri</strong>.
                </li>
                <li>
                    Jika perlu perubahan jadwal, silakan{' '}
                    <strong>hubungi panitia</strong>
                    {contact ? (
                        <>
                            {' '}
                            di <span className="break-words">{contact}</span>
                        </>
                    ) : (
                        ' melalui kontak yang tersedia'
                    )}
                    .
                </li>
            </ul>
        </div>
    );
}

/** Ringkasan jadwal: pratinjau sebelum disimpan, atau jadwal yang sudah terpilih. */
function ScheduleSummary({
    title,
    date,
    startsAt,
    endsAt,
    badge,
}: {
    title: string;
    date: string;
    startsAt: string;
    endsAt: string;
    badge?: string;
}) {
    return (
        <div className="overflow-hidden rounded-md border border-primary/30">
            <p className="flex items-center gap-2 bg-primary/10 px-3 py-2 text-sm font-semibold">
                <CalendarDays aria-hidden className="size-4 text-primary" />
                {title}
            </p>
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3 px-3 py-3">
                <div className="flex min-w-0 items-start gap-2">
                    <CalendarDays
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    />
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Hari, tanggal
                        </p>
                        <p className="text-sm font-semibold">
                            {formatFullDate(date)}
                        </p>
                    </div>
                </div>
                <div className="flex min-w-0 items-start gap-2">
                    <Clock
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    />
                    <div>
                        <p className="text-xs text-muted-foreground">Jam</p>
                        <p className="text-sm font-semibold tabular-nums">
                            {formatWitaTimeRange(startsAt, endsAt)}
                        </p>
                    </div>
                </div>
                {badge ? (
                    <span className="ml-auto inline-flex items-center gap-1 rounded-full border border-success/25 bg-success/15 px-2.5 py-0.5 text-xs font-medium text-success">
                        <Check aria-hidden className="size-3.5" />
                        {badge}
                    </span>
                ) : null}
            </div>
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
    const groupId = useId();
    const [preferredDate, setPreferredDate] = useState<string | null>(null);
    const [preferredSlot, setPreferredSlot] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [saving, setSaving] = useState(false);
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
    // Pilihan jam gugur sendiri bila slotnya penuh setelah polling.
    const selectedSlot =
        selectedDay?.slots.find(
            (slot) =>
                slot.starts_at === preferredSlot &&
                slot.bookable &&
                slot.status !== 'full',
        ) ?? null;

    const book = (): void => {
        if (!selectedDay || !selectedSlot) {
            return;
        }

        setSaving(true);
        setPosted(true);
        router.post(
            bookUrl,
            { date: selectedDay.date, time: selectedSlot.time },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Jadwal wawancara tersimpan.'),
                onFinish: () => {
                    setSaving(false);
                    setConfirming(false);
                },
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
            <div className="mb-3 flex items-start justify-between gap-2">
                <h3 className="flex min-w-0 items-center gap-2 text-sm font-semibold">
                    <CalendarClock className="size-4 shrink-0 text-primary" />
                    Jadwal tes dan wawancara
                </h3>
                {selection.disqualified_at ? (
                    <StatusBadge variant="destructive">Gugur</StatusBadge>
                ) : current ? (
                    selection.attendance === 'scheduled' ? null : (
                        <StatusBadge
                            variant={
                                selection.attendance === 'present'
                                    ? 'success'
                                    : 'attention'
                            }
                        >
                            {selection.attendance_label}
                        </StatusBadge>
                    )
                ) : selection.form_paid ? (
                    <StatusBadge variant="attention">Belum dipilih</StatusBadge>
                ) : null}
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
                <div className="space-y-3">
                    {sessionError ? (
                        <p
                            role="alert"
                            className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                        >
                            {sessionError}
                        </p>
                    ) : null}

                    {choosingOpen ? (
                        <div className="space-y-4 rounded-md border border-border p-3">
                            <fieldset className="space-y-2">
                                <legend className="mb-2">
                                    <StepTitle step={1}>
                                        Pilih hari wawancara
                                    </StepTitle>
                                </legend>
                                <div className="grid grid-cols-2 gap-2 min-[420px]:grid-cols-3 sm:grid-cols-5">
                                    {selection.days.map((day) => {
                                        const available = canChooseDay(day);
                                        const checked =
                                            selectedDay?.date === day.date;

                                        return (
                                            <label
                                                key={day.date}
                                                className={cn(
                                                    'relative flex min-w-0 cursor-pointer flex-col items-center gap-0.5 rounded-md border px-1.5 py-2 text-center transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring',
                                                    checked
                                                        ? 'border-primary bg-primary/10'
                                                        : 'border-border hover:border-primary/60',
                                                    !available &&
                                                        'cursor-not-allowed bg-muted text-muted-foreground hover:border-border',
                                                )}
                                            >
                                                <input
                                                    type="radio"
                                                    name={`${groupId}-day`}
                                                    value={day.date}
                                                    checked={checked}
                                                    disabled={!available}
                                                    onChange={() => {
                                                        setPreferredDate(
                                                            day.date,
                                                        );
                                                        setPreferredSlot(null);
                                                    }}
                                                    aria-label={`${formatFullDate(day.date)}. ${daySummary(day)}`}
                                                    className="sr-only"
                                                />
                                                {checked ? (
                                                    <CircleCheck
                                                        aria-hidden
                                                        className="absolute top-1 right-1 size-4 fill-primary text-primary-foreground"
                                                    />
                                                ) : null}
                                                <CalendarDays
                                                    aria-hidden
                                                    className="size-4 text-muted-foreground"
                                                />
                                                <span className="text-sm font-semibold">
                                                    {formatInterviewDate(
                                                        day.date,
                                                        { weekday: 'long' },
                                                    )}
                                                </span>
                                                <span className="text-xs">
                                                    {formatInterviewDate(
                                                        day.date,
                                                        {
                                                            day: 'numeric',
                                                            month: 'short',
                                                            year: 'numeric',
                                                        },
                                                    )}
                                                </span>
                                                <span className="text-[0.7rem] text-muted-foreground">
                                                    {daySummary(day)}
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </fieldset>

                            <div className="border-t border-border pt-3">
                                <fieldset className="space-y-2">
                                    <legend className="mb-2">
                                        <StepTitle step={2}>
                                            Pilih jam wawancara
                                        </StepTitle>
                                    </legend>
                                    {selectedDay ? (
                                        <div className="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2 lg:grid-cols-4">
                                            {selectedDay.slots.map((slot) => {
                                                const unavailable =
                                                    !slot.bookable ||
                                                    slot.status === 'full';
                                                const checked =
                                                    selectedSlot?.starts_at ===
                                                    slot.starts_at;
                                                const status = unavailable
                                                    ? slot.status === 'full' ||
                                                      slot.remaining === 0
                                                        ? 'Penuh'
                                                        : 'Sudah lewat'
                                                    : slotStatus(slot);

                                                return (
                                                    <label
                                                        key={slot.starts_at}
                                                        className={cn(
                                                            'flex min-w-0 cursor-pointer items-start gap-2 rounded-md border px-3 py-2 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring',
                                                            checked
                                                                ? 'border-primary bg-primary text-primary-foreground'
                                                                : 'border-border hover:border-primary/60',
                                                            unavailable &&
                                                                'cursor-not-allowed bg-muted text-muted-foreground hover:border-border',
                                                        )}
                                                    >
                                                        <input
                                                            type="radio"
                                                            name={`${groupId}-time`}
                                                            value={
                                                                slot.starts_at
                                                            }
                                                            checked={checked}
                                                            disabled={
                                                                unavailable
                                                            }
                                                            onChange={() =>
                                                                setPreferredSlot(
                                                                    slot.starts_at,
                                                                )
                                                            }
                                                            aria-label={`${formatWitaTimeRange(slot.starts_at, slot.ends_at)}. ${status}`}
                                                            className="peer sr-only"
                                                        />
                                                        <span
                                                            aria-hidden
                                                            className={cn(
                                                                'mt-0.5 grid size-4 shrink-0 place-items-center rounded-full border',
                                                                checked
                                                                    ? 'border-primary-foreground'
                                                                    : 'border-muted-foreground/60',
                                                            )}
                                                        >
                                                            {checked ? (
                                                                <span className="size-2 rounded-full bg-primary-foreground" />
                                                            ) : null}
                                                        </span>
                                                        <span className="min-w-0">
                                                            <span className="block text-sm font-semibold tabular-nums">
                                                                {formatWitaTimeRange(
                                                                    slot.starts_at,
                                                                    slot.ends_at,
                                                                ).replace(
                                                                    ' WITA',
                                                                    '',
                                                                )}
                                                            </span>
                                                            <span
                                                                className={cn(
                                                                    'block text-[0.7rem]',
                                                                    checked
                                                                        ? 'text-primary-foreground/85'
                                                                        : 'text-muted-foreground',
                                                                )}
                                                            >
                                                                {status}
                                                            </span>
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    ) : (
                                        <p className="rounded-md border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                                            Jadwal tidak tersedia.
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        Semua jam dalam WITA.
                                    </p>
                                </fieldset>
                            </div>
                        </div>
                    ) : null}

                    {choosingOpen ? (
                        <ScheduleRules contact={selection.contact} />
                    ) : null}

                    {current ? (
                        <ScheduleSummary
                            title="Jadwal wawancara Anda"
                            date={current.starts_at.slice(0, 10)}
                            startsAt={current.starts_at}
                            endsAt={current.ends_at}
                            badge="Terpilih"
                        />
                    ) : choosingOpen && selectedDay && selectedSlot ? (
                        <div className="space-y-2">
                            <ScheduleSummary
                                title="Pilihan Anda (belum disimpan)"
                                date={selectedDay.date}
                                startsAt={selectedSlot.starts_at}
                                endsAt={selectedSlot.ends_at}
                            />
                            <Dialog
                                open={confirming}
                                onOpenChange={(open) => {
                                    if (!saving) setConfirming(open);
                                }}
                            >
                                <DialogTrigger asChild>
                                    <Button
                                        type="button"
                                        className="min-h-11 w-full sm:w-auto"
                                        disabled={saving}
                                    >
                                        Simpan jadwal
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>
                                            Konfirmasi jadwal
                                        </DialogTitle>
                                        <DialogDescription>
                                            Jadwal tidak dapat diganti sendiri
                                            setelah disimpan
                                        </DialogDescription>
                                    </DialogHeader>
                                    <div className="rounded-md border border-border bg-muted/40 p-3 text-sm">
                                        <p className="font-medium">
                                            {formatFullDate(selectedDay.date)}
                                        </p>
                                        <p className="text-muted-foreground tabular-nums">
                                            {formatWitaTimeRange(
                                                selectedSlot.starts_at,
                                                selectedSlot.ends_at,
                                            )}
                                        </p>
                                    </div>
                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={saving}
                                            onClick={() => setConfirming(false)}
                                        >
                                            Batal
                                        </Button>
                                        <Button
                                            type="button"
                                            disabled={saving}
                                            onClick={book}
                                        >
                                            {saving ? <Spinner /> : null}
                                            Simpan jadwal
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>
                        </div>
                    ) : null}

                    {current && selection.locked ? (
                        <ContactMessage contact={selection.contact}>
                            Hubungi panitia untuk mengganti jadwal
                        </ContactMessage>
                    ) : null}

                    {!choosingOpen && !current && !selection.finished ? (
                        <ContactMessage contact={selection.contact}>
                            Silakan hubungi panitia untuk penjadwalan
                        </ContactMessage>
                    ) : null}
                </div>
            )}
        </section>
    );
}
