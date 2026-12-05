import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

export type YearOption = { value: string; label: string };

/** Pilih tahun ajaran untuk membuka arsip (ADR-061). Kosong = tahun ajaran aktif. */
export function YearSelect({
    years,
    value,
    onChange,
}: {
    years: YearOption[];
    value: number | null;
    onChange: (year: number | null) => void;
}) {
    if (years.length <= 1) return null;
    const active = years.find((y) => y.label.endsWith('(aktif)'))?.value;

    return (
        <Select
            value={value !== null ? String(value) : (active ?? '')}
            onValueChange={(v) => onChange(v === active ? null : Number(v))}
        >
            <SelectTrigger className="w-[230px]" aria-label="Tahun ajaran">
                <SelectValue placeholder="Tahun ajaran" />
            </SelectTrigger>
            <SelectContent>
                {years.map((y) => (
                    <SelectItem key={y.value} value={y.value}>
                        {y.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** Tombol dua pilihan: data berjalan atau data yang diarsipkan. */
export function ArchiveToggle({
    archived,
    onChange,
}: {
    archived: boolean;
    onChange: (archived: boolean) => void;
}) {
    return (
        <div
            role="group"
            aria-label="Tampilkan data"
            className="inline-flex rounded-md border border-input bg-card p-0.5 text-sm"
        >
            {[
                { on: false, label: 'Data berjalan' },
                { on: true, label: 'Arsip' },
            ].map((item) => (
                <button
                    key={item.label}
                    type="button"
                    aria-pressed={archived === item.on}
                    onClick={() => onChange(item.on)}
                    className={cn(
                        'rounded px-3 py-1.5 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        archived === item.on
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted',
                    )}
                >
                    {item.label}
                </button>
            ))}
        </div>
    );
}
