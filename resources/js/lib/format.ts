const WITA_TIMEZONE = 'Asia/Makassar';

const rupiahFormatter = new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 0,
});

const dateFormatter = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: WITA_TIMEZONE,
});

const timeFormatter = new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: WITA_TIMEZONE,
});

function toDate(value: string | Date): Date {
    return value instanceof Date ? value : new Date(value);
}

/**
 * Format nominal integer rupiah (mis. 1250000 -> "Rp 1.250.000", -50000 -> "-Rp 50.000").
 */
export function formatRupiah(amount: number): string {
    const prefix = amount < 0 ? '-Rp ' : 'Rp ';

    return `${prefix}${rupiahFormatter.format(Math.abs(Math.trunc(amount)))}`;
}

/**
 * Format tanggal dalam zona waktu WITA (mis. "26 Nov 2026").
 */
export function formatDate(value: string | Date): string {
    const date = toDate(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return dateFormatter.format(date);
}

/**
 * Format jam dalam zona waktu WITA (mis. "06.52").
 */
export function formatTime(value: string | Date): string {
    const date = toDate(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return timeFormatter.format(date).replace(':', '.');
}

/**
 * Format tanggal dan jam dalam zona waktu WITA (mis. "26 Nov 2026, 06.52").
 */
export function formatDateTime(value: string | Date): string {
    const date = toDate(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return `${formatDate(date)}, ${formatTime(date)}`;
}

const longDateFormatter = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: WITA_TIMEZONE,
});

/**
 * Format tanggal panjang dengan nama hari dalam WITA (mis. "Jumat, 27 November 2026").
 */
export function formatLongDate(value: string | Date): string {
    const date = toDate(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return longDateFormatter.format(date);
}

const numberFormatters = new Map<number, Intl.NumberFormat>();

/**
 * Format bilangan Indonesia: pemisah ribuan titik, koma desimal, maksimal 2 angka di
 * belakang koma (mis. 1250 -> "1.250", 87.333 -> "87,33").
 */
export function formatNumber(value: number, maximumFractionDigits = 2): string {
    let formatter = numberFormatters.get(maximumFractionDigits);

    if (formatter === undefined) {
        formatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits });
        numberFormatters.set(maximumFractionDigits, formatter);
    }

    return formatter.format(value);
}

const isoDateFormatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: WITA_TIMEZONE,
});

/**
 * Tanggal hari ini di WITA dalam format nilai input `yyyy-mm-dd`.
 */
export function todayIso(): string {
    return isoDateFormatter.format(new Date());
}

const monthYearFormatters = {
    long: new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }),
    short: new Intl.DateTimeFormat('id-ID', {
        month: 'short',
        year: '2-digit',
    }),
};

/**
 * Nama bulan dari kunci `yyyy-mm` (mis. "2026-12" -> "Desember 2026", atau "Des 26" untuk sumbu grafik).
 */
export function formatMonthYear(
    key: string,
    style: 'long' | 'short' = 'long',
): string {
    const date = new Date(`${key.slice(0, 7)}-01T12:00:00`);

    return Number.isNaN(date.getTime())
        ? '—'
        : monthYearFormatters[style].format(date);
}

/**
 * Jam teks `HH:MM[:SS]` dari server menjadi format tampilan `HH.MM`; kosong menjadi "—".
 */
export function formatClock(value: string | null | undefined): string {
    const match = /^(\d{2}):(\d{2})/.exec(value ?? '');

    return match ? `${match[1]}.${match[2]}` : '—';
}
