import { Head } from '@inertiajs/react';
import {
    Camera,
    CameraOff,
    Clock,
    IdCard,
    LogOut,
    Sunrise,
    TimerOff,
    Volume2,
    VolumeX,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import GateController from '@/actions/App/Http/Controllers/Gate/GateController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import KioskLayout from '@/layouts/kiosk-layout';
import type { CameraScannerHandle, ScanTone } from '@/lib/scanner';
import {
    playScanTone,
    speakIndonesian,
    startQrCameraScanner,
} from '@/lib/scanner';
import { cn } from '@/lib/utils';

type RecentScan = {
    id: number;
    photo_url: string | null;
    student_name: string;
    nis: string;
    unit: string;
    classroom: string;
    result: string;
    result_label: string;
    time_label: string;
};

type ScanOutcomeResponse = {
    accepted: boolean;
    code: string;
    message: string;
    tone: ScanTone;
    time_label: string;
    scan_id: number | null;
    student: {
        id: number;
        name: string;
        nis: string;
        unit: string;
        classroom: string;
        photo_url: string | null;
    } | null;
};

type TodayStats = { on_time: number; late: number; check_out: number };

type Props = {
    schoolName: string;
    operatorName: string;
    hasAdminAccess: boolean;
    recentScans: RecentScan[];
    todayStats: TodayStats;
    logoUrl: string | null;
};

const TIMEZONE = 'Asia/Makassar';
const GREETING_MS = 6000;
const VOICE_STORAGE_KEY = 'gate-voice';

const QUOTES = [
    'Datang tepat waktu adalah bagian dari akhlak mulia.',
    'Man jadda wajada — siapa bersungguh-sungguh, ia akan berhasil.',
    'Awali hari dengan bismillah, akhiri dengan alhamdulillah.',
    'Disiplin hari ini, keberhasilan esok hari.',
    'Ilmu adalah cahaya. Mari belajar dengan hati yang bersih.',
    'Senyum kepada saudaramu adalah sedekah.',
];

type Tone = 'success' | 'warning' | 'neutral' | 'error';

function toneOf(code: string): Tone {
    switch (code) {
        case 'on_time':
        case 'check_out':
            return 'success';
        case 'late':
            return 'warning';
        case 'duplicate':
        case 'outside_hours':
        case 'holiday':
            return 'neutral';
        default:
            return 'error';
    }
}

const TONE_STYLES: Record<
    Tone,
    { ring: string; chip: string; panel: string; bar: string }
> = {
    success: {
        ring: 'ring-emerald-400',
        chip: 'bg-emerald-100 text-emerald-800',
        panel: 'from-emerald-50 to-card',
        bar: 'bg-emerald-500',
    },
    warning: {
        ring: 'ring-amber-400',
        chip: 'bg-amber-100 text-amber-900',
        panel: 'from-amber-50 to-card',
        bar: 'bg-amber-500',
    },
    neutral: {
        ring: 'ring-slate-300',
        chip: 'bg-slate-100 text-slate-700',
        panel: 'from-slate-50 to-card',
        bar: 'bg-slate-400',
    },
    error: {
        ring: 'ring-red-300',
        chip: 'bg-red-100 text-red-800',
        panel: 'from-red-50 to-card',
        bar: 'bg-red-500',
    },
};

function firstName(name: string): string {
    return name.trim().split(/\s+/)[0] ?? name;
}

function initialsOf(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function hourNow(): number {
    return Number(
        new Intl.DateTimeFormat('en-GB', {
            hour: '2-digit',
            hour12: false,
            timeZone: TIMEZONE,
        }).format(new Date()),
    );
}

function dayGreeting(): string {
    const h = hourNow();

    if (h < 11) {
        return 'Selamat pagi';
    }

    if (h < 15) {
        return 'Selamat siang';
    }

    if (h < 18) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
}

/** Teks layar + kalimat yang diucapkan untuk setiap hasil scan. */
function greetingFor(outcome: ScanOutcomeResponse): {
    title: string;
    body: string;
    speech: string | null;
} {
    const student = outcome.student;

    if (!student) {
        return { title: outcome.message, body: '', speech: null };
    }

    const short = firstName(student.name);
    const full = student.name;

    switch (outcome.code) {
        case 'on_time':
            return {
                title: `Assalamu'alaikum, ${short}!`,
                body: 'Selamat datang. Kamu datang tepat waktu, semangat belajar hari ini!',
                speech: `Assalamu'alaikum, ${full}. Selamat datang, semangat belajar hari ini.`,
            };
        case 'late':
            return {
                title: `Assalamu'alaikum, ${short}`,
                body: 'Hari ini kamu terlambat. Tetap semangat, besok datang lebih awal ya.',
                speech: `Assalamu'alaikum, ${full}. Kamu terlambat hari ini. Besok datang lebih awal ya.`,
            };
        case 'check_out':
            return {
                title: `Sampai jumpa, ${short}!`,
                body: 'Terima kasih sudah belajar hari ini. Hati-hati di jalan.',
                speech: `Hati-hati di jalan, ${full}. Sampai jumpa besok.`,
            };
        case 'duplicate':
            return {
                title: `${short}, kehadiranmu sudah tercatat`,
                body: 'Tidak perlu scan ulang. Silakan lanjut.',
                speech: `${full}, kehadiranmu sudah tercatat.`,
            };
        default:
            return {
                title: full,
                body: outcome.message,
                speech: `${full}. ${outcome.message}.`,
            };
    }
}

function readXsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function useNow(): Date {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const id = window.setInterval(() => setNow(new Date()), 1000);

        return () => window.clearInterval(id);
    }, []);

    return now;
}

function Avatar({
    name,
    photoUrl,
    className,
}: {
    name: string;
    photoUrl: string | null;
    className?: string;
}) {
    const [failed, setFailed] = useState(false);

    return (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center overflow-hidden bg-primary/10 font-semibold text-primary',
                className,
            )}
        >
            {photoUrl && !failed ? (
                <img
                    src={photoUrl}
                    alt=""
                    className="size-full object-cover"
                    onError={() => setFailed(true)}
                />
            ) : (
                initialsOf(name)
            )}
        </span>
    );
}

export default function GateIndex({
    schoolName,
    operatorName,
    hasAdminAccess,
    recentScans: initialRecentScans,
    todayStats,
    logoUrl,
}: Props) {
    const now = useNow();
    const [tokenInput, setTokenInput] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [lastOutcome, setLastOutcome] = useState<ScanOutcomeResponse | null>(
        null,
    );
    const [outcomeKey, setOutcomeKey] = useState(0);
    const [recentScans, setRecentScans] =
        useState<RecentScan[]>(initialRecentScans);
    const [stats, setStats] = useState<TodayStats>(todayStats);
    const [cameraOpen, setCameraOpen] = useState(false);
    const [cameraError, setCameraError] = useState<string | null>(null);
    const [voiceOn, setVoiceOn] = useState<boolean>(
        () =>
            typeof window === 'undefined' ||
            window.localStorage.getItem(VOICE_STORAGE_KEY) !== 'off',
    );
    const [quoteIndex, setQuoteIndex] = useState(0);

    const inputRef = useRef<HTMLInputElement>(null);
    const videoRef = useRef<HTMLVideoElement>(null);
    const scannerRef = useRef<CameraScannerHandle | null>(null);
    const voiceOnRef = useRef(voiceOn);
    const lastCameraValueRef = useRef<{ value: string; at: number }>({
        value: '',
        at: 0,
    });

    voiceOnRef.current = voiceOn;

    const focusInput = useCallback((): void => {
        if (!cameraOpen) {
            inputRef.current?.focus();
        }
    }, [cameraOpen]);

    useEffect(() => {
        focusInput();
    }, [focusInput]);

    // Kutipan berganti setiap 10 detik selama layar menunggu.
    useEffect(() => {
        const id = window.setInterval(
            () => setQuoteIndex((i) => (i + 1) % QUOTES.length),
            10000,
        );

        return () => window.clearInterval(id);
    }, []);

    // Layar sambutan kembali ke posisi menunggu setelah beberapa detik.
    useEffect(() => {
        if (lastOutcome === null) {
            return;
        }

        const id = window.setTimeout(() => setLastOutcome(null), GREETING_MS);

        return () => window.clearTimeout(id);
    }, [lastOutcome, outcomeKey]);

    const showOutcome = useCallback((payload: ScanOutcomeResponse): void => {
        setLastOutcome(payload);
        setOutcomeKey((k) => k + 1);
        playScanTone(payload.tone);

        const speech = greetingFor(payload).speech;

        if (voiceOnRef.current && speech) {
            window.setTimeout(() => speakIndonesian(speech), 350);
        }
    }, []);

    const submitToken = useCallback(
        async (rawToken: string): Promise<void> => {
            const cleaned = rawToken.trim();

            if (!cleaned) {
                return;
            }

            setSubmitting(true);

            try {
                const response = await fetch(GateController.scan.url(), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-XSRF-TOKEN': readXsrfToken(),
                    },
                    body: JSON.stringify({
                        token: cleaned,
                        device_label: 'Gerbang',
                    }),
                });

                if (!response.ok) {
                    showOutcome({
                        accepted: false,
                        code: 'request_failed',
                        message:
                            response.status === 429
                                ? 'Terlalu banyak scan. Tunggu beberapa detik.'
                                : 'Gagal memproses scan. Periksa koneksi.',
                        tone: 'error',
                        time_label: '-',
                        scan_id: null,
                        student: null,
                    });

                    return;
                }

                const payload = (await response.json()) as ScanOutcomeResponse;
                showOutcome(payload);

                if (
                    payload.accepted &&
                    (payload.code === 'on_time' ||
                        payload.code === 'late' ||
                        payload.code === 'check_out')
                ) {
                    const key = payload.code;
                    setStats((s) => ({ ...s, [key]: s[key] + 1 }));
                }

                if (payload.student && payload.scan_id !== null) {
                    const entry: RecentScan = {
                        id: payload.scan_id,
                        photo_url: payload.student.photo_url,
                        student_name: payload.student.name,
                        nis: payload.student.nis,
                        unit: payload.student.unit,
                        classroom: payload.student.classroom,
                        result: payload.code,
                        result_label: payload.message,
                        time_label: payload.time_label,
                    };

                    setRecentScans((prev) => [entry, ...prev].slice(0, 10));
                }
            } catch {
                showOutcome({
                    accepted: false,
                    code: 'network_error',
                    message: 'Koneksi terputus saat mengirim scan.',
                    tone: 'error',
                    time_label: '-',
                    scan_id: null,
                    student: null,
                });
            } finally {
                setSubmitting(false);
                setTokenInput('');
                inputRef.current?.focus();
            }
        },
        [showOutcome],
    );

    useEffect(() => {
        if (!cameraOpen || !videoRef.current) {
            return;
        }

        let cancelled = false;
        setCameraError(null);

        void startQrCameraScanner(
            videoRef.current,
            (detected) => {
                const at = Date.now();

                if (
                    lastCameraValueRef.current.value === detected &&
                    at - lastCameraValueRef.current.at < 2500
                ) {
                    return;
                }

                lastCameraValueRef.current = { value: detected, at };
                void submitToken(detected);
            },
            (err) => {
                if (!cancelled) {
                    setCameraError(err);
                }
            },
        ).then((handle) => {
            if (cancelled) {
                handle.stop();
            } else {
                scannerRef.current = handle;
            }
        });

        return () => {
            cancelled = true;
            scannerRef.current?.stop();
            scannerRef.current = null;
        };
    }, [cameraOpen, submitToken]);

    const handleFormSubmit = (event: FormEvent): void => {
        event.preventDefault();
        void submitToken(tokenInput);
    };

    const toggleVoice = (): void => {
        const next = !voiceOn;
        setVoiceOn(next);
        window.localStorage.setItem(VOICE_STORAGE_KEY, next ? 'on' : 'off');

        if (next) {
            // Klik ini sekaligus "membuka" audio browser untuk ucapan berikutnya.
            speakIndonesian('Suara sambutan aktif.');
        } else {
            window.speechSynthesis?.cancel();
        }
    };

    const clock = new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
        timeZone: TIMEZONE,
    })
        .format(now)
        .replace(/:/g, '.');
    const dateLabel = new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: TIMEZONE,
    }).format(now);

    const tone = lastOutcome ? toneOf(lastOutcome.code) : null;
    const toneStyle = tone ? TONE_STYLES[tone] : null;
    const greeting = lastOutcome ? greetingFor(lastOutcome) : null;

    return (
        <KioskLayout
            schoolName={schoolName}
            kioskTitle="Scan Presensi Gerbang"
            operatorName={operatorName}
            hasAdminAccess={hasAdminAccess}
        >
            <Head title="Scan Presensi Gerbang" />

            {/* Pita sambutan: logo, salam, jam besar */}
            <section className="relative mb-6 overflow-hidden rounded-2xl bg-primary text-primary-foreground shadow-sm">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 opacity-[0.08]"
                    style={{
                        backgroundImage:
                            'radial-gradient(circle at 1px 1px, currentColor 1px, transparent 0)',
                        backgroundSize: '18px 18px',
                    }}
                />
                <div className="relative flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                    <div className="flex items-center gap-4">
                        {logoUrl && (
                            <img
                                src={logoUrl}
                                alt=""
                                className="size-14 rounded-xl bg-white/95 object-contain p-1.5"
                            />
                        )}
                        <div>
                            <p className="text-sm text-primary-foreground/80">
                                {dayGreeting()}, selamat datang di
                            </p>
                            <p className="text-xl font-semibold tracking-tight sm:text-2xl">
                                {schoolName}
                            </p>
                        </div>
                    </div>
                    <div className="sm:text-right">
                        <p
                            className="font-mono text-4xl font-semibold tracking-tight tabular-nums sm:text-5xl"
                            aria-live="off"
                        >
                            {clock}
                            <span className="ml-2 align-middle text-sm font-medium text-primary-foreground/70">
                                WITA
                            </span>
                        </p>
                        <p className="text-sm text-primary-foreground/80 capitalize">
                            {dateLabel}
                        </p>
                    </div>
                </div>
            </section>

            <div className="grid gap-6 lg:grid-cols-12">
                {/* Panggung scan */}
                <section className="space-y-4 lg:col-span-8">
                    <div
                        className={cn(
                            'relative flex min-h-[26rem] flex-col overflow-hidden rounded-2xl border bg-linear-to-b shadow-xs transition-colors duration-300',
                            toneStyle
                                ? `${toneStyle.panel} border-transparent`
                                : 'border-border from-card to-card',
                        )}
                        aria-live="polite"
                    >
                        {lastOutcome === null || greeting === null ? (
                            <div className="flex flex-1 flex-col items-center justify-center gap-6 px-6 py-10 text-center">
                                <div className="relative grid size-32 place-items-center">
                                    <span className="absolute inset-0 rounded-full bg-primary/15 motion-safe:animate-ping motion-safe:[animation-duration:2.2s]" />
                                    <span className="absolute inset-3 rounded-full bg-primary/10" />
                                    <span className="relative grid size-20 place-items-center rounded-2xl bg-primary text-primary-foreground shadow-md">
                                        <IdCard
                                            className="size-10"
                                            strokeWidth={1.5}
                                        />
                                    </span>
                                </div>
                                <div className="space-y-2">
                                    <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">
                                        Tempelkan kartu atau tunjukkan QR
                                    </h2>
                                    <p className="text-muted-foreground">
                                        Kehadiranmu langsung tercatat dan wali
                                        mendapat kabar.
                                    </p>
                                </div>
                                <p
                                    key={quoteIndex}
                                    className="max-w-md rounded-full bg-primary/5 px-4 py-2 text-sm text-primary italic motion-safe:animate-in motion-safe:duration-700 motion-safe:fade-in"
                                >
                                    “{QUOTES[quoteIndex]}”
                                </p>
                            </div>
                        ) : (
                            <div
                                key={outcomeKey}
                                className="flex flex-1 flex-col items-center justify-center gap-5 px-6 py-10 text-center motion-safe:animate-in motion-safe:duration-300 motion-safe:zoom-in-95 motion-safe:fade-in"
                            >
                                {lastOutcome.student ? (
                                    <Avatar
                                        name={lastOutcome.student.name}
                                        photoUrl={lastOutcome.student.photo_url}
                                        className={cn(
                                            'size-40 rounded-3xl text-5xl shadow-lg ring-4 ring-offset-4 ring-offset-card',
                                            toneStyle?.ring,
                                        )}
                                    />
                                ) : (
                                    <span className="grid size-28 place-items-center rounded-3xl bg-red-100 text-red-700">
                                        <TimerOff
                                            className="size-12"
                                            strokeWidth={1.5}
                                        />
                                    </span>
                                )}

                                <div className="space-y-2">
                                    <h2 className="text-3xl font-bold tracking-tight sm:text-4xl">
                                        {greeting.title}
                                    </h2>
                                    {greeting.body && (
                                        <p className="mx-auto max-w-lg text-lg text-muted-foreground">
                                            {greeting.body}
                                        </p>
                                    )}
                                </div>

                                {lastOutcome.student && (
                                    <div className="flex flex-wrap items-center justify-center gap-2 text-sm">
                                        <span
                                            className={cn(
                                                'rounded-full px-3 py-1 font-semibold',
                                                toneStyle?.chip,
                                            )}
                                        >
                                            {lastOutcome.message}
                                        </span>
                                        <span className="rounded-full bg-muted px-3 py-1 text-muted-foreground">
                                            {lastOutcome.student.classroom} ·{' '}
                                            {lastOutcome.student.unit}
                                        </span>
                                        <span className="inline-flex items-center gap-1 rounded-full bg-muted px-3 py-1 text-muted-foreground tabular-nums">
                                            <Clock
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            {lastOutcome.time_label} WITA
                                        </span>
                                    </div>
                                )}
                            </div>
                        )}

                        {lastOutcome && toneStyle && (
                            <span
                                key={`bar-${outcomeKey}`}
                                aria-hidden="true"
                                className={cn(
                                    'absolute bottom-0 left-0 h-1.5 w-full origin-left',
                                    toneStyle.bar,
                                )}
                                style={{
                                    animation: `gate-countdown ${GREETING_MS}ms linear forwards`,
                                }}
                            />
                        )}
                    </div>

                    {/* Masukan scanner + kontrol */}
                    <div className="space-y-3 rounded-2xl border border-border bg-card p-4 shadow-xs">
                        <form
                            onSubmit={handleFormSubmit}
                            className="flex flex-wrap gap-2"
                        >
                            <Input
                                ref={inputRef}
                                type="text"
                                value={tokenInput}
                                onChange={(e) => setTokenInput(e.target.value)}
                                onBlur={() => {
                                    window.setTimeout(focusInput, 120);
                                }}
                                placeholder="Menunggu kartu RFID / scanner QR…"
                                aria-label="Token kartu QR atau UID RFID"
                                autoComplete="off"
                                disabled={submitting}
                                className="h-12 min-w-56 flex-1 text-base"
                            />
                            <Button
                                type="submit"
                                disabled={submitting || !tokenInput.trim()}
                                className="min-h-12 px-5"
                            >
                                Proses
                            </Button>
                            <Button
                                type="button"
                                variant={cameraOpen ? 'secondary' : 'outline'}
                                className="min-h-12 gap-2"
                                onClick={() => setCameraOpen((open) => !open)}
                            >
                                {cameraOpen ? (
                                    <CameraOff className="size-4" />
                                ) : (
                                    <Camera className="size-4" />
                                )}
                                {cameraOpen ? 'Tutup kamera' : 'Kamera QR'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-12 gap-2"
                                aria-pressed={voiceOn}
                                onClick={toggleVoice}
                            >
                                {voiceOn ? (
                                    <Volume2 className="size-4" />
                                ) : (
                                    <VolumeX className="size-4" />
                                )}
                                {voiceOn ? 'Suara aktif' : 'Suara mati'}
                            </Button>
                        </form>

                        {cameraOpen && (
                            <div className="space-y-2">
                                <video
                                    ref={videoRef}
                                    muted
                                    playsInline
                                    className="aspect-video w-full rounded-xl bg-black object-cover"
                                />
                                {cameraError && (
                                    <p className="text-sm text-destructive">
                                        {cameraError}
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                </section>

                {/* Ringkasan hari ini + riwayat */}
                <aside className="space-y-4 lg:col-span-4">
                    <dl className="grid grid-cols-3 gap-3">
                        {(
                            [
                                {
                                    key: 'on_time',
                                    label: 'Tepat waktu',
                                    icon: Sunrise,
                                    cls: 'bg-emerald-50 text-emerald-800',
                                },
                                {
                                    key: 'late',
                                    label: 'Terlambat',
                                    icon: Clock,
                                    cls: 'bg-amber-50 text-amber-900',
                                },
                                {
                                    key: 'check_out',
                                    label: 'Pulang',
                                    icon: LogOut,
                                    cls: 'bg-sky-50 text-sky-900',
                                },
                            ] as const
                        ).map(({ key, label, icon: Icon, cls }) => (
                            <div
                                key={key}
                                className={cn('rounded-2xl p-3 shadow-xs', cls)}
                            >
                                <dt className="flex items-center gap-1.5 text-xs font-medium">
                                    <Icon
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    {label}
                                </dt>
                                <dd
                                    key={stats[key]}
                                    className="mt-1 text-3xl font-bold tabular-nums motion-safe:animate-in motion-safe:duration-300 motion-safe:zoom-in-90"
                                >
                                    {stats[key]}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    <section className="rounded-2xl border border-border bg-card p-4 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold">
                            Scan terakhir hari ini
                        </h2>
                        {recentScans.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Belum ada scan hari ini.
                            </p>
                        ) : (
                            <ul className="space-y-2">
                                {recentScans.map((item, index) => {
                                    const itemTone =
                                        TONE_STYLES[toneOf(item.result)];

                                    return (
                                        <li
                                            key={item.id}
                                            className={cn(
                                                'flex items-center gap-3 rounded-xl p-2',
                                                index === 0 &&
                                                    'bg-muted/60 motion-safe:animate-in motion-safe:duration-500 motion-safe:fade-in motion-safe:slide-in-from-top-2',
                                            )}
                                        >
                                            <Avatar
                                                name={item.student_name}
                                                photoUrl={item.photo_url}
                                                className="size-10 rounded-full text-sm"
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm font-medium">
                                                    {item.student_name}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {item.classroom} ·{' '}
                                                    {item.time_label} WITA
                                                </p>
                                            </div>
                                            <span
                                                className={cn(
                                                    'shrink-0 rounded-full px-2 py-0.5 text-xs font-medium',
                                                    itemTone.chip,
                                                )}
                                            >
                                                {item.result_label}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>
                </aside>
            </div>
        </KioskLayout>
    );
}
