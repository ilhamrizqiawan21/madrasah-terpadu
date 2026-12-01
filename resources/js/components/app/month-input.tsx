import { cn } from '@/lib/utils';

const MONTHS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

type MonthInputProps = {
    id?: string;
    /** Nilai `YYYY-MM`, atau kosong. */
    value: string;
    /** Bentuk sama dengan event input agar pemanggil `e.target.value` tetap berlaku. */
    onChange: (event: { target: { value: string } }) => void;
    className?: string;
    disabled?: boolean;
    'aria-label'?: string;
};

const selectClass =
    'h-full min-w-0 bg-transparent text-sm outline-none focus-visible:text-primary disabled:cursor-not-allowed';

/**
 * Pemilih bulan (`YYYY-MM`) berbahasa Indonesia. Pengganti `<input type="month">`, yang
 * mengikuti locale browser dan tampil "---------- ----" saat kosong (standar UI 07).
 */
export function MonthInput({
    id,
    value,
    onChange,
    className,
    disabled,
    'aria-label': ariaLabel,
}: MonthInputProps) {
    const match = /^(\d{4})-(\d{2})$/.exec(value);
    const year = match ? Number(match[1]) : null;
    const month = match ? match[2] : '';
    const thisYear = new Date().getFullYear();
    const years = Array.from(
        new Set([
            ...Array.from({ length: 8 }, (_, i) => thisYear - 5 + i),
            ...(year !== null ? [year] : []),
        ]),
    ).sort((a, b) => a - b);

    const emit = (nextYear: number | null, nextMonth: string): void =>
        onChange({
            target: {
                value:
                    nextMonth === ''
                        ? ''
                        : `${nextYear ?? thisYear}-${nextMonth}`,
            },
        });

    return (
        <div
            role="group"
            aria-label={ariaLabel}
            className={cn(
                'flex h-9 w-full items-center gap-1 rounded-md border border-input bg-card px-3 shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50',
                disabled && 'opacity-50',
                className,
            )}
        >
            <select
                id={id}
                aria-label="Bulan"
                className={cn(selectClass, 'flex-1')}
                value={month}
                disabled={disabled}
                onChange={(e) => emit(year, e.target.value)}
            >
                <option value="">Pilih bulan</option>
                {MONTHS.map((name, i) => (
                    <option key={name} value={String(i + 1).padStart(2, '0')}>
                        {name}
                    </option>
                ))}
            </select>
            <select
                aria-label="Tahun"
                className={cn(selectClass, 'w-16 tabular-nums')}
                value={year ?? thisYear}
                disabled={disabled}
                onChange={(e) => emit(Number(e.target.value), month || '01')}
            >
                {years.map((y) => (
                    <option key={y} value={y}>
                        {y}
                    </option>
                ))}
            </select>
        </div>
    );
}
