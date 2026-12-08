import { Head } from '@inertiajs/react';
import {
    Award,
    BookOpen,
    Briefcase,
    CalendarOff,
    Camera,
    CameraOff,
    CircleAlert,
    CircleCheck,
    CircleX,
    Clock,
    GraduationCap,
    Heart,
    IdCard,
    LogOut,
    MoonStar,
    School,
    Star,
    Sunrise,
    TimerOff,
    UserCheck,
    Volume2,
    VolumeX,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import GateController from '@/actions/App/Http/Controllers/Gate/GateController';
import { GateScenery } from '@/components/gate/gate-scenery';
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
    key?: string;
    id: number;
    kind?: 'student' | 'staff';
    photo_url: string | null;
    student_name: string;
    nis: string;
    unit: string;
    classroom: string;
    result: string;
    result_label: string;
    time_label: string;
};

type StaffOutcomeSubject = {
    id: number;
    name: string;
    short_name: string;
    nip: string | null;
    position: string | null;
    unit: string;
    photo_url: string | null;
};

type ScanOutcomeResponse = {
    accepted: boolean;
    code: string;
    message: string;
    tone: ScanTone;
    time_label: string;
    scan_id: number | null;
    staff_attendance_id?: number | null;
    student: {
        id: number;
        name: string;
        nis: string;
        unit: string;
        classroom: string;
        photo_url: string | null;
    } | null;
    staff?: StaffOutcomeSubject | null;
    linkable_uid?: string | null;
};

type StudentLinkCandidate = {
    id: number;
    name: string;
    nis: string;
    unit: string;
    classroom: string;
    has_rfid: boolean;
};

type StaffLinkCandidate = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    unit: string;
    has_rfid: boolean;
};

type TodayStats = { on_time: number; late: number; check_out: number };

type Props = {
    schoolName: string;
    operatorName: string;
    hasAdminAccess: boolean;
    recentScans: RecentScan[];
    todayStats: TodayStats;
    logoUrl: string | null;
    holidays: { unit: string; label: string }[];
    canLinkCards: boolean;
    canLinkStudents?: boolean;
    canLinkStaff?: boolean;
};

const TIMEZONE = 'Asia/Makassar';
const GREETING_MS = 6000;
const VOICE_STORAGE_KEY = 'gate-voice';

const VALUES = [
    { icon: UserCheck, title: 'Datang Tepat Waktu', note: 'Awal akhlak mulia' },
    { icon: BookOpen, title: 'Ilmu', note: 'Bekal hidup' },
    { icon: Heart, title: 'Akhlak', note: 'Cahaya diri' },
    { icon: Star, title: 'Prestasi', note: 'Untuk umat' },
    { icon: School, title: 'Madrasahku', note: 'Tempatku tumbuh' },
] as const;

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
        case 'blocked_by_admin_status':
            return 'neutral';
        case 'revoked_card':
        case 'unregistered_card':
        case 'inactive_staff':
        case 'inactive_student':
            return 'error';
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
        chip: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200',
        panel: 'from-emerald-50 to-white dark:from-emerald-950/40 dark:to-card',
        bar: 'bg-emerald-500',
    },
    warning: {
        ring: 'ring-amber-400',
        chip: 'bg-amber-100 text-amber-900 dark:bg-amber-950/70 dark:text-amber-200',
        panel: 'from-amber-50 to-white dark:from-amber-950/40 dark:to-card',
        bar: 'bg-amber-500',
    },
    neutral: {
        ring: 'ring-slate-300 dark:ring-slate-600',
        chip: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
        panel: 'from-slate-50 to-white dark:from-slate-900/60 dark:to-card',
        bar: 'bg-slate-400',
    },
    error: {
        ring: 'ring-red-300 dark:ring-red-700',
        chip: 'bg-red-100 text-red-800 dark:bg-red-950/70 dark:text-red-200',
        panel: 'from-red-50 to-white dark:from-red-950/40 dark:to-card',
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
function greetingFor(
    outcome: ScanOutcomeResponse,
    canLinkStaff = false,
): {
    title: string;
    body: string;
    speech: string | null;
} {
    const staff = outcome.staff ?? null;

    if (staff) {
        const short = firstName(staff.short_name || staff.name);
        const full = staff.name;

        switch (outcome.code) {
            case 'on_time':
                return {
                    title: `Selamat bertugas, ${short}!`,
                    body: 'Presensi masuk pegawai tercatat tepat waktu.',
                    speech: `Selamat datang, ${full}. Presensi masuk tercatat tepat waktu.`,
                };
            case 'late':
                return {
                    title: `Selamat bertugas, ${short}`,
                    body: 'Presensi masuk pegawai tercatat terlambat.',
                    speech: `Selamat datang, ${full}. Presensi tercatat terlambat.`,
                };
            case 'check_out':
                return {
                    title: `Sampai jumpa, ${short}!`,
                    body: 'Presensi pulang pegawai berhasil dicatat.',
                    speech: `Terima kasih atas pengabdian hari ini, ${full}.`,
                };
            case 'duplicate':
                return {
                    title: `${short}, presensi sudah tercatat`,
                    body: 'Kehadiran Anda hari ini sudah tercatat. Tidak perlu scan ulang.',
                    speech: `${full}, presensi hari ini sudah tercatat.`,
                };
            case 'outside_hours':
                return {
                    title: `${short}, di luar jam presensi`,
                    body: 'Kartu pegawai terbaca, tetapi di luar jam masuk atau pulang.',
                    speech: `${full}, di luar jam presensi.`,
                };
            case 'blocked_by_admin_status':
                return {
                    title: `${short}, sudah tercatat admin`,
                    body: outcome.message,
                    speech: `${full}, presensi hari ini sudah tercatat oleh admin.`,
                };
            case 'inactive_staff':
                return {
                    title: 'Akun pegawai tidak aktif',
                    body: outcome.message,
                    speech: 'Akun pegawai tidak aktif. Presensi tidak dicatat.',
                };
            case 'revoked_card':
                return {
                    title: `Kartu lama milik ${short}`,
                    body: outcome.linkable_uid
                        ? `${outcome.message} Kartu ini bisa dipakai lagi: hubungkan di bawah.`
                        : outcome.message,
                    speech: 'Kartu ini sudah tidak berlaku. Gunakan kartu terbaru.',
                };
            default:
                return {
                    title: full,
                    body: outcome.message,
                    speech: `${full}. ${outcome.message}.`,
                };
        }
    }

    const student = outcome.student;

    if (!student) {
        if (outcome.code === 'unregistered_card') {
            return {
                title: 'Kartu belum terdaftar',
                body: outcome.linkable_uid
                    ? canLinkStaff
                        ? `Kode kartu ${outcome.linkable_uid}. Pilih siswa atau pegawai di bawah untuk menghubungkan.`
                        : `Kode kartu ${outcome.linkable_uid}. Pilih siswa di bawah untuk menghubungkan.`
                    : 'Kartu ini belum terhubung ke siswa atau pegawai mana pun. Hubungi admin untuk mendaftarkannya.',
                speech: 'Kartu belum terdaftar.',
            };
        }

        if (outcome.code === 'revoked_card') {
            return {
                title: 'Kartu sudah tidak berlaku',
                body: outcome.linkable_uid
                    ? `${outcome.message} Kartu ini bisa dipakai lagi: hubungkan di bawah.`
                    : outcome.message,
                speech: 'Kartu ini sudah tidak berlaku. Gunakan kartu terbaru.',
            };
        }

        if (outcome.code === 'inactive_staff') {
            return {
                title: 'Akun pegawai tidak aktif',
                body: outcome.message,
                speech: 'Akun pegawai tidak aktif. Presensi tidak dicatat.',
            };
        }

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
        case 'holiday':
            return {
                title: `${short}, hari ini libur`,
                body: outcome.message,
                speech: `${full}, hari ini libur. Presensi tidak dicatat.`,
            };
        case 'revoked_card':
            return {
                title: `Kartu lama milik ${short}`,
                body: outcome.linkable_uid
                    ? `${outcome.message} Kartu ini bisa dipakai lagi: hubungkan di bawah.`
                    : outcome.message,
                speech: 'Kartu ini sudah tidak berlaku. Gunakan kartu terbaru.',
            };
        case 'outside_hours':
            return {
                title: `${short}, di luar jam presensi`,
                body: 'Kartu terbaca, tetapi presensi tidak dicatat karena di luar jam masuk atau pulang.',
                speech: `${full}, di luar jam presensi.`,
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
    holidays,
    canLinkCards,
    canLinkStudents = canLinkCards,
    canLinkStaff = false,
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
    // Seperti e-absensi: abaikan hasil kamera selama scan sebelumnya masih dikirim.
    const busyRef = useRef(false);
    const lastCameraValueRef = useRef<{ value: string; at: number }>({
        value: '',
        at: 0,
    });

    voiceOnRef.current = voiceOn;

    // Saat pop-up "hubungkan kartu" terbuka, kolom scanner tidak boleh merebut fokus.
    const linkingRef = useRef(false);

    const focusInput = useCallback((): void => {
        if (!cameraOpen && !linkingRef.current) {
            inputRef.current?.focus({ preventScroll: true });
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
        if (lastOutcome === null || lastOutcome.linkable_uid) {
            return;
        }

        const id = window.setTimeout(() => setLastOutcome(null), GREETING_MS);

        return () => window.clearTimeout(id);
    }, [lastOutcome, outcomeKey]);

    const showOutcome = useCallback(
        (payload: ScanOutcomeResponse): void => {
            setLastOutcome(payload);
            setOutcomeKey((k) => k + 1);
            playScanTone(payload.tone);

            const speech = greetingFor(payload, canLinkStaff).speech;

            if (voiceOnRef.current && speech) {
                window.setTimeout(() => speakIndonesian(speech), 350);
            }
        },
        [canLinkStaff],
    );

    const submitToken = useCallback(
        async (rawToken: string): Promise<void> => {
            const cleaned = rawToken.trim();

            if (!cleaned) {
                return;
            }

            busyRef.current = true;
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
                    payload.student &&
                    (payload.code === 'on_time' ||
                        payload.code === 'late' ||
                        payload.code === 'check_out')
                ) {
                    const key = payload.code;
                    setStats((s) => ({ ...s, [key]: s[key] + 1 }));
                }

                if (payload.student && payload.scan_id !== null) {
                    const entry: RecentScan = {
                        key: `student-${payload.scan_id}-${Date.now()}`,
                        id: payload.scan_id,
                        kind: 'student',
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
                } else if (
                    payload.staff &&
                    payload.accepted &&
                    payload.staff_attendance_id
                ) {
                    const entry: RecentScan = {
                        key: `staff-${payload.staff_attendance_id}-${Date.now()}`,
                        id: payload.staff_attendance_id,
                        kind: 'staff',
                        photo_url: payload.staff.photo_url,
                        student_name: payload.staff.name,
                        nis: payload.staff.nip ?? '-',
                        unit: payload.staff.unit,
                        classroom: payload.staff.position || 'Pegawai',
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
                busyRef.current = false;
                setSubmitting(false);
                setTokenInput('');
                inputRef.current?.focus({ preventScroll: true });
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

                if (busyRef.current) {
                    return;
                }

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
    const greeting = lastOutcome
        ? greetingFor(lastOutcome, canLinkStaff)
        : null;
    const stageSubject = lastOutcome?.staff ?? lastOutcome?.student ?? null;

    const quoteLeft = QUOTES[quoteIndex % QUOTES.length];
    const quoteRight = QUOTES[(quoteIndex + 3) % QUOTES.length];

    return (
        <KioskLayout
            schoolName={schoolName}
            kioskTitle="Scan Presensi Gerbang"
            operatorName={operatorName}
            hasAdminAccess={hasAdminAccess}
            fullWidth
        >
            <Head title="Scan Presensi Gerbang" />

            {holidays.length > 0 && (
                <div
                    role="status"
                    className="mb-4 flex items-center gap-3 rounded-2xl border-2 border-amber-400 bg-amber-50 px-5 py-3 text-amber-950 shadow-sm"
                >
                    <CalendarOff
                        className="size-7 shrink-0 text-amber-600"
                        aria-hidden="true"
                    />
                    <div>
                        <p className="text-base font-bold">
                            Hari ini libur sekolah
                        </p>
                        <p className="text-sm">
                            {holidays
                                .map((h) => `${h.unit}: ${h.label}`)
                                .join(' · ')}
                            . Kartu tetap terbaca, tetapi presensi tidak
                            dicatat.
                        </p>
                    </div>
                </div>
            )}

            {/* Panggung bergambar */}
            <section className="relative flex min-h-[calc(100svh-7rem)] flex-col overflow-hidden rounded-3xl border border-[#c9a85a]/40 shadow-md">
                <GateScenery />

                <div className="relative z-10 flex flex-1 flex-col">
                    {/* Baris atas: identitas, hadis, jam */}
                    <div className="grid items-start gap-4 p-5 sm:p-8 md:grid-cols-[1fr_auto_1fr]">
                        <div className="flex items-center gap-3">
                            <span className="grid size-16 shrink-0 place-items-center overflow-hidden rounded-2xl border-2 border-[#c9a85a]/70 bg-white shadow-md">
                                {logoUrl ? (
                                    <img
                                        src={logoUrl}
                                        alt=""
                                        className="size-full object-contain p-1"
                                    />
                                ) : (
                                    <School className="size-8 text-emerald-800" />
                                )}
                            </span>
                            <div className="min-w-0">
                                <p className="truncate text-2xl font-extrabold tracking-tight text-emerald-950 uppercase sm:text-3xl">
                                    {schoolName}
                                </p>
                                <p className="text-xs font-semibold tracking-[0.2em] text-emerald-800/80 uppercase">
                                    Berilmu · Berakhlak · Berprestasi
                                </p>
                            </div>
                        </div>

                        <div className="hidden min-w-80 rounded-t-[999px] rounded-b-2xl border border-[#c9a85a]/60 bg-[#fbf3d9]/90 px-10 pt-6 pb-4 text-center shadow-sm backdrop-blur md:block">
                            <p
                                lang="ar"
                                dir="rtl"
                                className="font-serif text-2xl leading-relaxed text-emerald-950"
                            >
                                طَلَبُ الْعِلْمِ فَرِيضَةٌ عَلَى كُلِّ مُسْلِمٍ
                            </p>
                            <p className="mt-1 text-sm text-emerald-950/80 italic">
                                “Menuntut ilmu itu wajib bagi setiap muslim.”
                            </p>
                            <p className="text-xs text-emerald-950/60">
                                (HR. Ibnu Majah)
                            </p>
                        </div>

                        <div className="justify-self-start rounded-2xl border border-white/10 bg-emerald-950/90 px-5 py-3 text-white shadow-lg backdrop-blur md:justify-self-end">
                            <p className="text-sm text-white/80 capitalize">
                                {dateLabel}
                            </p>
                            <p
                                className="font-mono text-4xl font-bold tracking-tight tabular-nums"
                                aria-live="off"
                            >
                                {clock}
                                <span className="ml-2 align-middle text-xs font-semibold text-amber-300">
                                    WITA
                                </span>
                            </p>
                        </div>
                    </div>

                    {/* Baris tengah: kutipan kiri, kartu utama, kutipan kanan */}
                    <div className="grid flex-1 items-center gap-6 px-5 pb-6 sm:px-8 lg:grid-cols-[13rem_minmax(0,1fr)_13rem]">
                        <QuoteBubble icon={MoonStar} text={quoteLeft} />

                        <div
                            className={cn(
                                'relative mx-auto flex min-h-[24rem] w-full max-w-3xl flex-col overflow-hidden rounded-3xl border bg-linear-to-b shadow-2xl backdrop-blur transition-colors duration-300',
                                toneStyle
                                    ? `${toneStyle.panel} border-white dark:border-border`
                                    : 'border-white from-white/95 to-white/90 dark:border-border dark:from-card/95 dark:to-card/90',
                            )}
                            aria-live="polite"
                        >
                            {lastOutcome === null || greeting === null ? (
                                <div className="flex flex-1 flex-col items-center justify-center gap-5 px-6 py-10 text-center">
                                    <div className="relative grid size-32 place-items-center">
                                        <span className="absolute inset-0 rounded-full bg-emerald-500/20 motion-safe:animate-ping motion-safe:[animation-duration:2.2s]" />
                                        <span className="absolute inset-3 rounded-full bg-emerald-500/10" />
                                        <span className="relative grid size-20 place-items-center rounded-2xl border-2 border-emerald-700 bg-emerald-50 text-emerald-800 shadow-md dark:border-emerald-500 dark:bg-emerald-950/60 dark:text-emerald-200">
                                            <IdCard
                                                className="size-10"
                                                strokeWidth={1.5}
                                            />
                                        </span>
                                    </div>
                                    <div className="space-y-2">
                                        <p className="text-sm font-medium text-emerald-700 dark:text-emerald-300">
                                            {dayGreeting()}, selamat datang di{' '}
                                            {schoolName}
                                        </p>
                                        <h2 className="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl dark:text-foreground">
                                            Silakan tempelkan kartu santri atau
                                            pegawai
                                        </h2>
                                        <p className="text-slate-600 dark:text-muted-foreground">
                                            Tempelkan kartu RFID pada sensor
                                            atau arahkan QR ke kamera gerbang.
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap justify-center gap-2 text-sm">
                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 font-semibold text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200">
                                            <Sunrise className="size-4" />
                                            {stats.on_time} tepat waktu
                                        </span>
                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 font-semibold text-amber-900 dark:bg-amber-950/70 dark:text-amber-200">
                                            <Clock className="size-4" />
                                            {stats.late} terlambat
                                        </span>
                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-sky-100 px-3 py-1 font-semibold text-sky-900 dark:bg-sky-950/70 dark:text-sky-200">
                                            <LogOut className="size-4" />
                                            {stats.check_out} pulang
                                        </span>
                                    </div>
                                </div>
                            ) : (
                                <div
                                    key={outcomeKey}
                                    className="flex flex-1 flex-col items-center justify-center gap-5 px-6 py-8 text-center motion-safe:animate-in motion-safe:duration-300 motion-safe:zoom-in-95 motion-safe:fade-in"
                                >
                                    {stageSubject ? (
                                        <div className="relative">
                                            <span
                                                aria-hidden="true"
                                                className={cn(
                                                    'absolute -inset-3 rounded-[2rem] opacity-40 motion-safe:animate-ping motion-safe:[animation-duration:1.6s] motion-safe:[animation-iteration-count:2]',
                                                    toneStyle?.bar,
                                                )}
                                            />
                                            <Avatar
                                                name={stageSubject.name}
                                                photoUrl={
                                                    stageSubject.photo_url
                                                }
                                                className={cn(
                                                    'relative size-44 rounded-[1.75rem] text-6xl shadow-xl ring-4 ring-offset-4 ring-offset-white dark:ring-offset-card',
                                                    toneStyle?.ring,
                                                )}
                                            />
                                        </div>
                                    ) : (
                                        <span className="grid size-28 place-items-center rounded-3xl bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300">
                                            <TimerOff
                                                className="size-12"
                                                strokeWidth={1.5}
                                            />
                                        </span>
                                    )}

                                    <div className="space-y-2">
                                        {lastOutcome.staff && (
                                            <div className="flex flex-col items-center gap-1">
                                                <span className="inline-flex items-center gap-1.5 rounded-full bg-primary px-3 py-1 text-xs font-semibold text-primary-foreground">
                                                    <Briefcase
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    Pegawai
                                                </span>
                                                <p className="text-lg font-bold text-slate-900 dark:text-foreground">
                                                    {lastOutcome.staff.name}
                                                </p>
                                            </div>
                                        )}
                                        <h2 className="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl dark:text-foreground">
                                            {greeting.title}
                                        </h2>
                                        {greeting.body && (
                                            <p className="mx-auto max-w-lg text-lg text-slate-600 dark:text-muted-foreground">
                                                {greeting.body}
                                            </p>
                                        )}
                                    </div>

                                    {lastOutcome.staff ? (
                                        <div className="flex flex-wrap items-center justify-center gap-2 text-sm">
                                            <span
                                                className={cn(
                                                    'rounded-full px-3 py-1 font-semibold',
                                                    toneStyle?.chip,
                                                )}
                                            >
                                                {lastOutcome.message}
                                            </span>
                                            <span className="rounded-full bg-slate-100 px-3 py-1 text-slate-700 dark:bg-muted dark:text-muted-foreground">
                                                {lastOutcome.staff.position ||
                                                    'Pegawai'}{' '}
                                                · {lastOutcome.staff.unit}
                                                {lastOutcome.staff.nip
                                                    ? ` · NIP ${lastOutcome.staff.nip}`
                                                    : ''}
                                            </span>
                                            {lastOutcome.time_label !== '-' && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-slate-700 tabular-nums dark:bg-muted dark:text-muted-foreground">
                                                    <Clock
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    {lastOutcome.time_label}{' '}
                                                    WITA
                                                </span>
                                            )}
                                        </div>
                                    ) : (
                                        lastOutcome.student && (
                                            <div className="flex flex-wrap items-center justify-center gap-2 text-sm">
                                                <span
                                                    className={cn(
                                                        'rounded-full px-3 py-1 font-semibold',
                                                        toneStyle?.chip,
                                                    )}
                                                >
                                                    {lastOutcome.message}
                                                </span>
                                                <span className="rounded-full bg-slate-100 px-3 py-1 text-slate-600 dark:bg-muted dark:text-muted-foreground">
                                                    {
                                                        lastOutcome.student
                                                            .classroom
                                                    }{' '}
                                                    · {lastOutcome.student.unit}
                                                </span>
                                                <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-slate-600 tabular-nums dark:bg-muted dark:text-muted-foreground">
                                                    <Clock
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    {lastOutcome.time_label}{' '}
                                                    WITA
                                                </span>
                                            </div>
                                        )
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

                        <QuoteBubble icon={Award} text={quoteRight} />
                    </div>

                    {/* Pita nilai */}
                    <ul className="grid grid-cols-2 gap-x-4 gap-y-3 border-t-4 border-[#c9a85a] bg-emerald-950/95 px-5 py-4 text-white sm:grid-cols-3 lg:grid-cols-5 lg:px-10">
                        {VALUES.map(({ icon: Icon, title, note }) => (
                            <li key={title} className="flex items-center gap-3">
                                <span className="grid size-10 shrink-0 place-items-center rounded-full bg-emerald-800 text-amber-300">
                                    <Icon className="size-5" />
                                </span>
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-semibold">
                                        {title}
                                    </span>
                                    <span className="block truncate text-xs text-white/70">
                                        {note}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            {/* Panel operator: masukan scanner + riwayat */}
            <div className="mt-6 grid gap-6 lg:grid-cols-12">
                <div className="min-w-0 space-y-3 rounded-2xl border border-border bg-card p-4 shadow-xs lg:col-span-5">
                    <h2 className="text-sm font-semibold">Panel petugas</h2>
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
                            className="h-12 min-w-0 flex-1 text-base sm:min-w-56"
                        />
                        <Button
                            type="submit"
                            disabled={submitting || !tokenInput.trim()}
                            className="min-h-12 px-5"
                        >
                            Proses
                        </Button>
                    </form>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant={cameraOpen ? 'secondary' : 'outline'}
                            className="min-h-11 gap-2"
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
                            className="min-h-11 gap-2"
                            aria-pressed={voiceOn}
                            onClick={toggleVoice}
                        >
                            {voiceOn ? (
                                <Volume2 className="size-4" />
                            ) : (
                                <VolumeX className="size-4" />
                            )}
                            {voiceOn ? 'Suara sambutan aktif' : 'Suara mati'}
                        </Button>
                    </div>

                    {cameraOpen && (
                        <div className="space-y-2">
                            <div className="relative overflow-hidden rounded-xl bg-black">
                                <video
                                    ref={videoRef}
                                    muted
                                    playsInline
                                    className="aspect-video w-full object-contain"
                                />
                            </div>
                            {cameraError ? (
                                <p className="text-sm text-destructive">
                                    {cameraError}
                                </p>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Kamera aktif. Dekatkan QR kartu 10–20 cm dan
                                    tahan sebentar sampai terdengar bunyi dan
                                    muncul pemberitahuan.
                                </p>
                            )}
                        </div>
                    )}
                </div>

                <section className="min-w-0 rounded-2xl border border-border bg-card p-4 shadow-xs lg:col-span-7">
                    <h2 className="mb-3 text-sm font-semibold">
                        Scan terakhir hari ini
                    </h2>
                    {recentScans.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            Belum ada scan hari ini.
                        </p>
                    ) : (
                        <ul className="grid gap-2 sm:grid-cols-2">
                            {recentScans.map((item, index) => {
                                const itemTone =
                                    TONE_STYLES[toneOf(item.result)];

                                return (
                                    <li
                                        key={
                                            item.key ??
                                            `${item.kind ?? 'student'}-${item.id}`
                                        }
                                        className={cn(
                                            'flex min-w-0 items-center gap-3 rounded-xl border border-border p-2',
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
                                            <div className="flex items-center gap-1.5">
                                                <p className="truncate text-sm font-medium">
                                                    {item.student_name}
                                                </p>
                                                {item.kind === 'staff' && (
                                                    <span className="shrink-0 rounded bg-primary/15 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                                                        Pegawai
                                                    </span>
                                                )}
                                            </div>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {item.classroom} ·{' '}
                                                {item.kind === 'staff'
                                                    ? `${item.unit} · `
                                                    : ''}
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
            </div>

            {lastOutcome && greeting && (
                <ScanResultPopup
                    key={outcomeKey}
                    outcome={lastOutcome}
                    title={greeting.title}
                    body={greeting.body}
                    canLink={canLinkCards}
                    canLinkStudents={canLinkStudents}
                    canLinkStaff={canLinkStaff}
                    onLinkingChange={(on) => {
                        linkingRef.current = on;
                    }}
                    onClose={() => {
                        linkingRef.current = false;
                        setLastOutcome(null);
                        window.setTimeout(focusInput, 50);
                    }}
                />
            )}
        </KioskLayout>
    );
}

function QuoteBubble({
    icon: Icon,
    text,
}: {
    icon: typeof Award;
    text: string;
}) {
    return (
        <figure className="hidden rounded-t-[999px] rounded-b-3xl border border-[#c9a85a]/60 bg-[#fffaf0]/85 px-5 pt-8 pb-6 text-center shadow-md backdrop-blur lg:block">
            <Icon
                className="mx-auto mb-3 size-6 text-amber-600"
                aria-hidden="true"
            />
            <blockquote
                key={text}
                className="text-sm leading-relaxed font-semibold text-emerald-950 motion-safe:animate-in motion-safe:duration-700 motion-safe:fade-in"
            >
                “{text}”
            </blockquote>
        </figure>
    );
}

const POPUP_STYLES: Record<
    Tone,
    { box: string; icon: typeof CircleCheck; label: string; bar: string }
> = {
    success: {
        box: 'border-emerald-500 bg-emerald-50 text-emerald-950',
        icon: CircleCheck,
        label: 'PRESENSI BERHASIL',
        bar: 'bg-emerald-500',
    },
    warning: {
        box: 'border-amber-500 bg-amber-50 text-amber-950',
        icon: CircleCheck,
        label: 'TERCATAT · TERLAMBAT',
        bar: 'bg-amber-500',
    },
    neutral: {
        box: 'border-sky-500 bg-sky-50 text-sky-950',
        icon: CircleAlert,
        label: 'TIDAK DICATAT',
        bar: 'bg-sky-500',
    },
    error: {
        box: 'border-red-500 bg-red-50 text-red-950',
        icon: CircleX,
        label: 'SCAN GAGAL',
        bar: 'bg-red-500',
    },
};

function popupStyleFor(outcome: ScanOutcomeResponse): {
    box: string;
    icon: typeof CircleCheck;
    label: string;
    bar: string;
} {
    const tone = toneOf(outcome.code);
    const isStaff = Boolean(outcome.staff);

    if (outcome.code === 'revoked_card') {
        return { ...POPUP_STYLES.error, label: 'KARTU SUDAH TIDAK BERLAKU' };
    }

    if (outcome.code === 'unregistered_card') {
        return { ...POPUP_STYLES.error, label: 'KARTU BELUM TERDAFTAR' };
    }

    if (outcome.code === 'inactive_staff') {
        return { ...POPUP_STYLES.error, label: 'PEGAWAI · AKUN NONAKTIF' };
    }

    if (outcome.code === 'holiday') {
        return {
            box: 'border-amber-500 bg-amber-50 text-amber-950',
            icon: CalendarOff,
            label: 'HARI LIBUR · KARTU TERBACA',
            bar: 'bg-amber-500',
        };
    }

    if (outcome.code === 'blocked_by_admin_status') {
        return {
            ...POPUP_STYLES.neutral,
            label: isStaff
                ? 'PEGAWAI · SUDAH TERCATAT ADMIN'
                : 'SUDAH TERCATAT ADMIN',
        };
    }

    if (outcome.code === 'duplicate') {
        return {
            ...POPUP_STYLES.neutral,
            label: isStaff ? 'PEGAWAI · SUDAH TERCATAT' : 'SUDAH TERCATAT',
        };
    }

    if (outcome.code === 'outside_hours') {
        return {
            ...POPUP_STYLES.neutral,
            label: isStaff ? 'PEGAWAI · DI LUAR JAM PRESENSI' : 'TIDAK DICATAT',
        };
    }

    if (isStaff && tone === 'success') {
        return {
            ...POPUP_STYLES.success,
            label: 'PEGAWAI · PRESENSI BERHASIL',
        };
    }

    if (isStaff && tone === 'warning') {
        return {
            ...POPUP_STYLES.warning,
            label: 'PEGAWAI · TERCATAT TERLAMBAT',
        };
    }

    return POPUP_STYLES[tone];
}

/** Pop-up hasil scan di tengah layar: terlihat di posisi gulir mana pun (termasuk saat memakai kamera). */
function ScanResultPopup({
    outcome,
    title,
    body,
    canLink,
    canLinkStudents,
    canLinkStaff,
    onLinkingChange,
    onClose,
}: {
    outcome: ScanOutcomeResponse;
    title: string;
    body: string;
    canLink: boolean;
    canLinkStudents: boolean;
    canLinkStaff: boolean;
    onLinkingChange: (on: boolean) => void;
    onClose: () => void;
}) {
    const style = popupStyleFor(outcome);
    const linkable = canLink && Boolean(outcome.linkable_uid);
    const Icon = style.icon;
    const student = outcome.student;
    const staff = outcome.staff ?? null;

    return (
        <div
            className="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4 motion-safe:animate-in motion-safe:fade-in"
            onClick={linkable ? undefined : onClose}
            role="presentation"
        >
            <div
                role="alertdialog"
                aria-live="assertive"
                aria-label={style.label}
                className={cn(
                    'relative w-full max-w-lg overflow-hidden rounded-3xl border-4 p-6 text-center shadow-2xl motion-safe:animate-in motion-safe:zoom-in-95 sm:p-8',
                    style.box,
                )}
            >
                <Icon className="mx-auto size-20" aria-hidden="true" />
                <p className="mt-3 text-sm font-bold tracking-widest">
                    {style.label}
                </p>
                {staff ? (
                    <div className="mt-4 flex items-center justify-center gap-3">
                        <Avatar
                            name={staff.name}
                            photoUrl={staff.photo_url}
                            className="size-16 rounded-2xl text-xl ring-2 ring-white"
                        />
                        <div className="text-left">
                            <span className="inline-flex items-center gap-1 rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground">
                                <Briefcase
                                    className="size-3"
                                    aria-hidden="true"
                                />
                                Pegawai
                            </span>
                            <p className="mt-0.5 text-xl font-bold">
                                {staff.name}
                            </p>
                            <p className="text-sm opacity-80">
                                {staff.position || 'Pegawai'} · {staff.unit}
                                {staff.nip ? ` · NIP ${staff.nip}` : ''}
                            </p>
                        </div>
                    </div>
                ) : (
                    student && (
                        <div className="mt-4 flex items-center justify-center gap-3">
                            {student.photo_url ? (
                                <img
                                    src={student.photo_url}
                                    alt=""
                                    className="size-16 rounded-2xl object-cover ring-2 ring-white"
                                />
                            ) : null}
                            <div className="text-left">
                                <p className="text-xl font-bold">
                                    {student.name}
                                </p>
                                <p className="text-sm opacity-80">
                                    {student.classroom} · {student.unit} · NIS{' '}
                                    {student.nis}
                                </p>
                            </div>
                        </div>
                    )
                )}
                <p className="mt-4 text-lg font-semibold">{title}</p>
                {body && <p className="mt-1 text-base opacity-90">{body}</p>}
                {staff &&
                    !linkable &&
                    outcome.code !== 'inactive_staff' &&
                    outcome.code !== 'blocked_by_admin_status' && (
                        <p className="mt-2 inline-flex rounded-full bg-black/5 px-3 py-1 text-sm font-semibold">
                            Status: {outcome.message}
                        </p>
                    )}
                {outcome.time_label !== '-' && !linkable && (
                    <p className="mt-3 text-3xl font-bold tabular-nums">
                        {outcome.time_label} WITA
                    </p>
                )}
                {linkable && outcome.linkable_uid ? (
                    <LinkRfidPanel
                        uid={outcome.linkable_uid}
                        canLinkStudents={canLinkStudents}
                        canLinkStaff={canLinkStaff}
                        onLinkingChange={onLinkingChange}
                        onClose={onClose}
                    />
                ) : (
                    <span
                        className={cn(
                            'absolute inset-x-0 bottom-0 h-1.5 origin-left',
                            style.bar,
                        )}
                        style={{
                            animation: `gate-popup-timer ${GREETING_MS}ms linear forwards`,
                        }}
                    />
                )}
                <style>{`@keyframes gate-popup-timer{from{transform:scaleX(1)}to{transform:scaleX(0)}}`}</style>
            </div>
        </div>
    );
}

/**
 * ADR-038 & ADR-071: kartu RFID yang belum terdaftar (atau sudah dicabut) dihubungkan
 * langsung dari gerbang ke siswa atau pegawai (pegawai butuh izin `users.manage`).
 */
function LinkRfidPanel({
    uid,
    canLinkStudents,
    canLinkStaff,
    onLinkingChange,
    onClose,
}: {
    uid: string;
    canLinkStudents: boolean;
    canLinkStaff: boolean;
    onLinkingChange: (on: boolean) => void;
    onClose: () => void;
}) {
    const [targetType, setTargetType] = useState<'student' | 'staff'>(
        canLinkStudents ? 'student' : 'staff',
    );
    const [query, setQuery] = useState('');
    const [studentResults, setStudentResults] = useState<
        StudentLinkCandidate[]
    >([]);
    const [staffResults, setStaffResults] = useState<StaffLinkCandidate[]>([]);
    const [searching, setSearching] = useState(false);
    const [saving, setSaving] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [done, setDone] = useState<string | null>(null);

    useEffect(() => {
        onLinkingChange(true);

        return () => onLinkingChange(false);
    }, [onLinkingChange]);

    useEffect(() => {
        const term = query.trim();

        if (term.length < 2) {
            setStudentResults([]);
            setStaffResults([]);

            return;
        }

        const searchUrl =
            targetType === 'staff'
                ? GateController.searchStaff.url()
                : GateController.searchStudents.url();

        const controller = new AbortController();
        const id = window.setTimeout(() => {
            setSearching(true);
            fetch(`${searchUrl}?q=${encodeURIComponent(term)}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((r) => (r.ok ? r.json() : { data: [] }))
                .then(
                    (json: {
                        data: StudentLinkCandidate[] | StaffLinkCandidate[];
                    }) => {
                        if (targetType === 'staff') {
                            setStaffResults(json.data as StaffLinkCandidate[]);
                        } else {
                            setStudentResults(
                                json.data as StudentLinkCandidate[],
                            );
                        }
                    },
                )
                .catch(() => undefined)
                .finally(() => setSearching(false));
        }, 250);

        return () => {
            window.clearTimeout(id);
            controller.abort();
        };
    }, [query, targetType]);

    const switchTarget = (next: 'student' | 'staff'): void => {
        if (next === targetType) {
            return;
        }

        setTargetType(next);
        setStudentResults([]);
        setStaffResults([]);
        setError(null);
    };

    const link = async (
        candidateId: number,
        kind: 'student' | 'staff',
    ): Promise<void> => {
        setSaving(candidateId);
        setError(null);

        try {
            const payload =
                kind === 'staff'
                    ? { staff_id: candidateId, uid }
                    : { student_id: candidateId, uid };

            const response = await fetch(GateController.linkRfid.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
                body: JSON.stringify(payload),
            });
            const json = (await response.json()) as { message?: string };

            if (!response.ok) {
                setError(json.message ?? 'Gagal menghubungkan kartu.');

                return;
            }

            setDone(json.message ?? 'Kartu terhubung.');
            playScanTone('success');
            window.setTimeout(onClose, 2500);
        } catch {
            setError('Koneksi terputus. Coba lagi.');
        } finally {
            setSaving(null);
        }
    };

    if (done) {
        return (
            <p className="mt-5 rounded-xl bg-emerald-100 p-4 text-base font-semibold text-emerald-900">
                {done}
            </p>
        );
    }

    const activeResultsCount =
        targetType === 'staff' ? staffResults.length : studentResults.length;

    return (
        <div className="mt-5 space-y-3 text-left">
            {canLinkStudents && canLinkStaff && (
                <div
                    role="tablist"
                    aria-label="Pilih jenis pemegang kartu"
                    className="grid grid-cols-2 gap-1.5 rounded-xl border border-border bg-card p-1"
                >
                    <button
                        type="button"
                        role="tab"
                        aria-selected={targetType === 'student'}
                        onClick={() => switchTarget('student')}
                        className={cn(
                            'inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg px-3 text-sm font-semibold transition-colors',
                            targetType === 'student'
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'text-card-foreground hover:bg-muted',
                        )}
                    >
                        <GraduationCap className="size-4" aria-hidden="true" />
                        Siswa
                    </button>
                    <button
                        type="button"
                        role="tab"
                        aria-selected={targetType === 'staff'}
                        onClick={() => switchTarget('staff')}
                        className={cn(
                            'inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg px-3 text-sm font-semibold transition-colors',
                            targetType === 'staff'
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'text-card-foreground hover:bg-muted',
                        )}
                    >
                        <Briefcase className="size-4" aria-hidden="true" />
                        Pegawai
                    </button>
                </div>
            )}
            <label
                htmlFor="gate-link-search"
                className="block text-sm font-semibold"
            >
                {targetType === 'staff'
                    ? 'Hubungkan kartu ini ke pegawai'
                    : 'Hubungkan kartu ini ke siswa'}
            </label>
            <Input
                id="gate-link-search"
                autoFocus
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder={
                    targetType === 'staff'
                        ? 'Ketik nama atau NIP pegawai…'
                        : 'Ketik nama atau NIS siswa…'
                }
                autoComplete="off"
                className="h-11 border-border bg-card text-base text-card-foreground"
            />
            {error && (
                <p className="text-sm font-medium text-red-700">{error}</p>
            )}
            <ul className="max-h-56 space-y-1 overflow-y-auto">
                {targetType === 'student'
                    ? studentResults.map((c) => (
                          <li key={`student-${c.id}`}>
                              <button
                                  type="button"
                                  disabled={saving !== null}
                                  onClick={() => void link(c.id, 'student')}
                                  className="flex w-full items-center justify-between gap-3 rounded-lg border border-border bg-card px-3 py-2 text-left text-card-foreground shadow-xs hover:bg-muted disabled:opacity-60"
                              >
                                  <span>
                                      <span className="block font-semibold">
                                          {c.name}
                                      </span>
                                      <span className="block text-xs text-muted-foreground">
                                          {c.classroom} · {c.unit} · NIS {c.nis}
                                          {c.has_rfid
                                              ? ' · RFID lama akan diganti'
                                              : ''}
                                      </span>
                                  </span>
                                  <span className="text-sm font-semibold text-primary">
                                      {saving === c.id ? 'Menyimpan…' : 'Pilih'}
                                  </span>
                              </button>
                          </li>
                      ))
                    : staffResults.map((c) => (
                          <li key={`staff-${c.id}`}>
                              <button
                                  type="button"
                                  disabled={saving !== null}
                                  onClick={() => void link(c.id, 'staff')}
                                  className="flex w-full items-center justify-between gap-3 rounded-lg border border-border bg-card px-3 py-2 text-left text-card-foreground shadow-xs hover:bg-muted disabled:opacity-60"
                              >
                                  <span>
                                      <span className="block font-semibold">
                                          {c.name}
                                      </span>
                                      <span className="block text-xs text-muted-foreground">
                                          {c.position || 'Pegawai'} · {c.unit}
                                          {c.nip ? ` · NIP ${c.nip}` : ''}
                                          {c.has_rfid
                                              ? ' · RFID lama akan diganti'
                                              : ''}
                                      </span>
                                  </span>
                                  <span className="text-sm font-semibold text-primary">
                                      {saving === c.id ? 'Menyimpan…' : 'Pilih'}
                                  </span>
                              </button>
                          </li>
                      ))}
                {query.trim().length >= 2 &&
                    !searching &&
                    activeResultsCount === 0 && (
                        <li className="px-1 text-sm opacity-80">
                            {targetType === 'staff'
                                ? 'Pegawai tidak ditemukan.'
                                : 'Siswa tidak ditemukan.'}
                        </li>
                    )}
            </ul>
            <div className="flex justify-end">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onClose}
                    className="border-border bg-card text-card-foreground hover:bg-muted"
                >
                    Batal
                </Button>
            </div>
        </div>
    );
}
