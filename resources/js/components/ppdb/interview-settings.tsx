import { useForm } from '@inertiajs/react';
import { CalendarDays, Clock, Info, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import { FormDialog } from '@/components/app/form-dialog';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/** Payload `PpdbWave::interviewSettings()` (ADR-058). Kunci hari ISO 1 (Senin) – 5 (Jumat). */
export type InterviewSettings = {
    hours: Record<number, string[]>;
    capacity: number;
    window_days: number;
    duration_minutes: number;
};

export const WEEKDAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
const HOUR_OPTIONS = [
    '07:00',
    '08:00',
    '09:00',
    '10:00',
    '11:00',
    '12:00',
    '13:00',
    '14:00',
    '15:00',
];

export function hourRange(time: string, durationMinutes: number): string {
    const [h, m] = time.split(':').map(Number);
    const end = h * 60 + m + durationMinutes;
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${pad(h)}.${pad(m)}–${pad(Math.floor(end / 60))}.${pad(end % 60)}`;
}

/** Ringkas hari yang jamnya sama: "Senin – Kamis", "Jumat". */
export function groupedHours(
    settings: InterviewSettings,
): { days: string; times: string[] }[] {
    const groups: { from: number; to: number; times: string[] }[] = [];
    for (let day = 1; day <= 5; day++) {
        const times = settings.hours[day] ?? [];
        if (times.length === 0) continue;
        const last = groups.at(-1);
        if (last && last.to === day - 1 && last.times.join() === times.join()) {
            last.to = day;
        } else {
            groups.push({ from: day, to: day, times });
        }
    }

    return groups.map((group) => ({
        days:
            group.from === group.to
                ? WEEKDAYS[group.from - 1]
                : `${WEEKDAYS[group.from - 1]} – ${WEEKDAYS[group.to - 1]}`,
        times: group.times,
    }));
}

/** Ringkasan pengaturan wawancara (dipakai Dashboard PPDB dan tab jadwal gelombang). */
export function InterviewSettingsSummary({
    settings,
}: {
    settings: InterviewSettings;
}) {
    const groups = groupedHours(settings);
    const activeDays = Object.entries(settings.hours)
        .filter(([, times]) => times.length > 0)
        .map(([day]) => Number(day));
    const contiguous =
        activeDays.length > 0 &&
        activeDays.every((day, i) => i === 0 || day === activeDays[i - 1] + 1);
    const dayLabel =
        activeDays.length === 0
            ? 'Belum ada'
            : contiguous
              ? `${WEEKDAYS[activeDays[0] - 1]} – ${WEEKDAYS[activeDays.at(-1)! - 1]}`
              : activeDays.map((day) => WEEKDAYS[day - 1]).join(', ');

    const rows = [
        { icon: CalendarDays, label: 'Hari wawancara', value: dayLabel },
        ...groups.map((group) => ({
            icon: Clock,
            label: `Jam ${group.days}`,
            value: group.times
                .map((time) => hourRange(time, settings.duration_minutes))
                .join(', '),
        })),
        {
            icon: Users,
            label: 'Kuota per jam',
            value: `${settings.capacity} peserta`,
        },
        {
            icon: Info,
            label: 'Waktu memilih',
            value: `${settings.window_days} hari kerja sejak formulir lunas`,
        },
    ];

    return (
        <dl className="space-y-2.5 text-sm">
            {rows.map((row) => (
                <div
                    key={row.label}
                    className="grid grid-cols-[1.25rem_minmax(0,8.5rem)_1fr] items-start gap-x-2"
                >
                    <row.icon
                        aria-hidden
                        className="mt-0.5 size-4 text-muted-foreground"
                    />
                    <dt className="text-muted-foreground">{row.label}</dt>
                    <dd className="font-medium tabular-nums">{row.value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function InterviewSettingsDialog({
    waveId,
    settings,
    open,
    onOpenChange,
}: {
    waveId: number;
    settings: InterviewSettings;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const initial = () => ({
        hours: Object.fromEntries(
            WEEKDAYS.map((_, i) => [i + 1, [...(settings.hours[i + 1] ?? [])]]),
        ) as Record<number, string[]>,
        capacity: String(settings.capacity),
        window_days: String(settings.window_days),
    });
    const form = useForm(initial());

    const toggle = (day: number, time: string): void => {
        const current = form.data.hours[day] ?? [];
        form.setData('hours', {
            ...form.data.hours,
            [day]: current.includes(time)
                ? current.filter((t) => t !== time)
                : [...current, time].sort(),
        });
        form.clearErrors('hours');
    };

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        form.put(
            PpdbSelectionSessionController.configureInterview.url(waveId),
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    form.setData(initial());
                    form.clearErrors();
                }
                onOpenChange(next);
            }}
            title="Pengaturan wawancara"
            description="Berlaku untuk pilihan berikutnya. Peserta yang sudah memilih tetap pada jadwalnya."
            onSubmit={submit}
            processing={form.processing}
            submitLabel="Simpan pengaturan"
        >
            <fieldset className="space-y-3">
                <legend className="text-sm font-medium">
                    Jam wawancara per hari (WITA)
                </legend>
                {WEEKDAYS.map((name, i) => {
                    const day = i + 1;
                    const selected = form.data.hours[day] ?? [];

                    return (
                        <div key={name} className="space-y-1.5">
                            <p className="text-sm text-muted-foreground">
                                {name}
                                {selected.length === 0 &&
                                    ' · tidak ada wawancara'}
                            </p>
                            <div
                                role="group"
                                aria-label={`Jam wawancara ${name}`}
                                className="flex flex-wrap gap-1.5"
                            >
                                {HOUR_OPTIONS.map((time) => {
                                    const on = selected.includes(time);

                                    return (
                                        <button
                                            key={time}
                                            type="button"
                                            aria-pressed={on}
                                            onClick={() => toggle(day, time)}
                                            className={cn(
                                                'h-8 min-w-14 rounded-md border px-2 text-sm tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                                on
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border bg-background hover:border-primary/60',
                                            )}
                                        >
                                            {time.replace(':', '.')}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    );
                })}
                <InputError message={form.errors.hours} />
            </fieldset>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-2">
                    <Label htmlFor="interview-capacity">
                        Kuota per jam (peserta)
                    </Label>
                    <Input
                        id="interview-capacity"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={50}
                        value={form.data.capacity}
                        onChange={(event) =>
                            form.setData('capacity', event.target.value)
                        }
                    />
                    <InputError message={form.errors.capacity} />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="interview-window">
                        Waktu memilih (hari kerja)
                    </Label>
                    <Input
                        id="interview-window"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={15}
                        value={form.data.window_days}
                        onChange={(event) =>
                            form.setData('window_days', event.target.value)
                        }
                    />
                    <InputError message={form.errors.window_days} />
                </div>
            </div>
        </FormDialog>
    );
}
