import { Head } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import GuardianLayout from '@/layouts/guardian-layout';
import { cn } from '@/lib/utils';

type Lesson = {
    id: number;
    period: string;
    starts_at: string;
    ends_at: string;
    subject: string;
    teacher: string;
    room: string | null;
};

type Props = {
    student: { id: number; name: string };
    classroom: string | null;
    today: number;
    days: { weekday: number; label: string; lessons: Lesson[] }[];
};

const time = (value: string): string => value.replace(':', '.');

export default function GuardianSchedule({
    student,
    classroom,
    today,
    days,
}: Props) {
    const empty = days.every((day) => day.lessons.length === 0);

    return (
        <GuardianLayout title="Jadwal Pelajaran">
            <Head title={`Jadwal Pelajaran — ${student.name}`} />

            <div className="space-y-4">
                <div>
                    <h1 className="text-lg font-semibold tracking-tight">
                        Jadwal pelajaran
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {classroom
                            ? `Kelas ${classroom} · ${student.name}`
                            : student.name}
                    </p>
                </div>

                {empty ? (
                    <EmptyState
                        icon={CalendarClock}
                        title="Jadwal belum tersedia"
                        description="Sekolah belum mengisi jadwal pelajaran untuk kelas ini."
                    />
                ) : (
                    days.map((day) => (
                        <section
                            key={day.weekday}
                            aria-labelledby={`day-${day.weekday}`}
                            className={cn(
                                'overflow-hidden rounded-xl border bg-card shadow-xs',
                                day.weekday === today
                                    ? 'border-primary'
                                    : 'border-border',
                            )}
                        >
                            <h2
                                id={`day-${day.weekday}`}
                                className="flex items-center justify-between border-b border-border px-4 py-2.5 text-sm font-semibold"
                            >
                                {day.label}
                                {day.weekday === today && (
                                    <span className="text-xs font-medium text-primary">
                                        Hari ini
                                    </span>
                                )}
                            </h2>
                            {day.lessons.length === 0 ? (
                                <p className="px-4 py-3 text-sm text-muted-foreground">
                                    Tidak ada pelajaran.
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {day.lessons.map((lesson) => (
                                        <li
                                            key={lesson.id}
                                            className="flex gap-3 px-4 py-2.5"
                                        >
                                            <span className="w-24 shrink-0 text-xs text-muted-foreground tabular-nums">
                                                {time(lesson.starts_at)}–
                                                {time(lesson.ends_at)}
                                            </span>
                                            <span className="min-w-0">
                                                <span className="block text-sm font-medium text-foreground">
                                                    {lesson.subject}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {lesson.teacher}
                                                    {lesson.room
                                                        ? ` · ${lesson.room}`
                                                        : ''}
                                                </span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    ))
                )}
            </div>
        </GuardianLayout>
    );
}
