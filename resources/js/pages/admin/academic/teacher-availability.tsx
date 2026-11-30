import { Head, Link, router } from '@inertiajs/react';
import { Ban, Check } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';
import LessonScheduleController from '@/actions/App/Http/Controllers/Admin/LessonScheduleController';
import TeacherAvailabilityController from '@/actions/App/Http/Controllers/Admin/TeacherAvailabilityController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };
type TeacherOption = Option & { blocked: number };
type Period = {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string;
    is_lesson: boolean;
    kind_label: string;
};
type Day = { value: number; label: string; periods: Period[] };

type Props = {
    unitOptions: Option[];
    unitId: number | null;
    teacherOptions: TeacherOption[];
    teacherId: number | null;
    days: Day[];
    blocked: string[];
};

const dot = (t: string) => t.slice(0, 5).replace(':', '.');

export default function TeacherAvailability({
    unitOptions,
    unitId,
    teacherOptions,
    teacherId,
    days,
    blocked,
}: Props) {
    const [selected, setSelected] = useState<Set<string>>(
        () => new Set(blocked),
    );
    const [saving, setSaving] = useState(false);
    const initial = useMemo(() => [...blocked].sort().join(','), [blocked]);
    // Ganti guru/unit atau selesai simpan → ikuti data server.
    const [loaded, setLoaded] = useState(`${teacherId}|${unitId}|${initial}`);
    const current = `${teacherId}|${unitId}|${initial}`;
    if (loaded !== current) {
        setLoaded(current);
        setSelected(new Set(blocked));
    }
    const dirty = [...selected].sort().join(',') !== initial;

    // Baris = urutan slot (posisi), karena tiap hari bisa punya slot berbeda (mis. Jumat).
    const rowCount = Math.max(0, ...days.map((d) => d.periods.length));
    const teacherName =
        teacherOptions.find((t) => t.value === String(teacherId))?.label ?? '';

    const go = (query: Record<string, string>) =>
        router.get(TeacherAvailabilityController.index.url(), query, {
            preserveScroll: true,
            replace: true,
        });

    const toggle = (key: string) =>
        setSelected((prev) => {
            const next = new Set(prev);
            if (next.has(key)) {
                next.delete(key);
            } else {
                next.add(key);
            }

            return next;
        });

    const toggleDay = (day: Day) => {
        const keys = day.periods
            .filter((p) => p.is_lesson)
            .map((p) => `${day.value}-${p.id}`);
        const allBlocked = keys.every((k) => selected.has(k));
        setSelected((prev) => {
            const next = new Set(prev);
            keys.forEach((k) => (allBlocked ? next.delete(k) : next.add(k)));

            return next;
        });
    };

    const save = () => {
        if (unitId === null || teacherId === null) {
            return;
        }
        router.put(
            TeacherAvailabilityController.update.url(),
            {
                unit_id: unitId,
                teacher_id: teacherId,
                slots: [...selected].map((k) => {
                    const [weekday, period] = k.split('-').map(Number);

                    return { weekday, lesson_period_id: period };
                }),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    };

    const picker = (
        label: string,
        value: string | undefined,
        options: Option[],
        onChange: (v: string) => void,
        className: string,
    ) => (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger className={className} aria-label={label}>
                <SelectValue placeholder={label} />
            </SelectTrigger>
            <SelectContent>
                {options.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {o.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akademik', href: '#' },
                {
                    title: 'Ketersediaan Guru',
                    href: TeacherAvailabilityController.index.url(),
                },
            ]}
        >
            <Head title="Ketersediaan Guru" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Ketersediaan Guru"
                    description="Tandai jam ketika guru tidak bisa mengajar. Jadwal tetap bisa diisi di jam itu, tetapi akan muncul peringatan."
                    actions={
                        <Button
                            type="button"
                            onClick={save}
                            disabled={!dirty || saving || teacherId === null}
                        >
                            {saving && <Spinner />}
                            Simpan ketersediaan
                        </Button>
                    }
                />

                <div className="flex flex-wrap gap-2">
                    {picker(
                        'Pilih unit',
                        unitId === null ? undefined : String(unitId),
                        unitOptions,
                        (v) => go({ unit: v }),
                        'w-full @lg:w-56',
                    )}
                    {picker(
                        'Pilih guru',
                        teacherId === null ? undefined : String(teacherId),
                        teacherOptions.map((t) => ({
                            value: t.value,
                            label:
                                t.blocked > 0
                                    ? `${t.label} · ${t.blocked} jam tidak bisa`
                                    : t.label,
                        })),
                        (v) => go({ unit: String(unitId ?? ''), teacher: v }),
                        'w-full @lg:w-80',
                    )}
                </div>

                {rowCount === 0 || teacherId === null ? (
                    <EmptyState
                        title={
                            teacherId === null
                                ? 'Belum ada guru aktif'
                                : 'Belum ada jam pelajaran'
                        }
                        description={
                            teacherId === null
                                ? 'Tambahkan pengguna berperan Guru terlebih dahulu.'
                                : 'Isi jam pelajaran unit ini dulu agar ketersediaan bisa ditandai.'
                        }
                        action={
                            teacherId !== null ? (
                                <Button asChild variant="outline">
                                    <Link
                                        href={LessonScheduleController.periods.url()}
                                    >
                                        Buka Jam Pelajaran
                                    </Link>
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <>
                        <p className="text-sm text-muted-foreground">
                            Klik sel untuk menandai{' '}
                            <span className="font-medium text-foreground">
                                {teacherName}
                            </span>{' '}
                            tidak bisa mengajar. Klik nama hari untuk menandai
                            atau membuka satu hari penuh.{' '}
                            <span className="tabular-nums">
                                {selected.size}
                            </span>{' '}
                            jam ditandai.
                        </p>
                        <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                            <table className="w-full min-w-[44rem] border-collapse text-sm">
                                <caption className="sr-only">
                                    Ketersediaan {teacherName}
                                </caption>
                                <thead>
                                    <tr className="border-b border-border">
                                        <th className="w-16 px-3 py-2">
                                            Urutan
                                        </th>
                                        {days.map((d) => (
                                            <th key={d.value} className="p-1">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleDay(d)}
                                                    className="w-full rounded-md px-2 py-1 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                >
                                                    {d.label}
                                                </button>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {Array.from(
                                        { length: rowCount },
                                        (_, i) => (
                                            <tr key={i}>
                                                <th
                                                    scope="row"
                                                    className="px-3 py-2 text-center text-xs font-medium text-muted-foreground tabular-nums"
                                                >
                                                    {i + 1}
                                                </th>
                                                {days.map((d) => {
                                                    const p = d.periods[i];
                                                    if (!p) {
                                                        return (
                                                            <td key={d.value} />
                                                        );
                                                    }
                                                    if (!p.is_lesson) {
                                                        return (
                                                            <td
                                                                key={d.value}
                                                                className="bg-muted/40 px-2 py-2 text-center text-xs text-muted-foreground"
                                                            >
                                                                {p.kind_label}
                                                            </td>
                                                        );
                                                    }
                                                    const key = `${d.value}-${p.id}`;
                                                    const off =
                                                        selected.has(key);

                                                    return (
                                                        <td
                                                            key={d.value}
                                                            className="p-1"
                                                        >
                                                            <button
                                                                type="button"
                                                                aria-pressed={
                                                                    off
                                                                }
                                                                aria-label={`${d.label} ${p.name}: ${off ? 'tidak bisa' : 'bisa'}`}
                                                                onClick={() =>
                                                                    toggle(key)
                                                                }
                                                                className={cn(
                                                                    'flex w-full items-center justify-between gap-2 rounded-md border px-2 py-1.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                                                    off
                                                                        ? 'border-destructive/30 bg-destructive/10 text-destructive'
                                                                        : 'border-border hover:bg-muted',
                                                                )}
                                                            >
                                                                <span>
                                                                    <span className="block text-xs font-medium">
                                                                        {p.name}
                                                                    </span>
                                                                    <span className="block text-xs text-muted-foreground tabular-nums">
                                                                        {dot(
                                                                            p.starts_at,
                                                                        )}
                                                                        –
                                                                        {dot(
                                                                            p.ends_at,
                                                                        )}
                                                                    </span>
                                                                </span>
                                                                {off ? (
                                                                    <Ban
                                                                        className="size-4 shrink-0"
                                                                        strokeWidth={
                                                                            1.75
                                                                        }
                                                                    />
                                                                ) : (
                                                                    <Check
                                                                        className="size-4 shrink-0 text-muted-foreground/60"
                                                                        strokeWidth={
                                                                            1.75
                                                                        }
                                                                    />
                                                                )}
                                                            </button>
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>
        </StaffLayout>
    );
}

TeacherAvailability.layout = (page: ReactNode) => page;
