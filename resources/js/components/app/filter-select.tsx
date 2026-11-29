import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Option = { value: string; label: string };

/** Saringan pilihan tunggal dengan opsi "semua" (nilai kosong). */
export function FilterSelect({
    label,
    all,
    value,
    options,
    onChange,
}: {
    label: string;
    all: string;
    value: string;
    options: Option[];
    onChange: (v: string) => void;
}) {
    return (
        <Select
            value={value === '' ? 'all' : value}
            onValueChange={(v) => onChange(v === 'all' ? '' : v)}
        >
            <SelectTrigger className="w-full sm:w-48" aria-label={label}>
                <SelectValue placeholder={all} />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value="all">{all}</SelectItem>
                {options.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {o.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
