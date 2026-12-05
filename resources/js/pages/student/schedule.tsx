import { Head } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import StudentLayout from '@/layouts/student-layout';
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
    student: {
        id: number;
        name: string;
        nis: string;
        nisn: string | null;
        unit: string;
        classroom: string | null;
    };
    classroom: string | null;
    today: number;
    days: { weekday: number; label: string; lessons: Lesson[] }[];
};

const time = (value: string): string => value.replace(':', '.');

export default function StudentSchedule({
    student,
    classroom,
    today,
    days,
}: Props) {
    const empty = days.every((day) => day.lessons.length === 0);

    return (
        <>
            <Head title={`Jadwal — ${student.name}`} />

            <div className="space-y-4">
                <div>
                    <h2 className="text-lg font-semibold tracking-tight">
                        Jadwal pelajaran
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {classroom
                            ? `Kelas ${classroom}`
                            : 'Belum terdaftar di rombel aktif'}
                    </p>
                </div>

                {empty ? (
                    <EmptyState
                        icon={CalendarClock}
                        title="Jadwal belum tersedia"
                        description="Sekolah belum mengisi jadwal pelajaran untuk kelas kamu."
                    />
                ) : (
                    days.map((day) => (
                        <section
                            key={day.weekday}
                            aria-labelledby={`student-day-${day.weekday}`}
                            className={cn(
                                'overflow-hidden rounded-xl border bg-card shadow-xs',
                                day.weekday === today
                                    ? 'border-primary'
                                    : 'border-border',
                            )}
                        >
                            <h3
                                id={`student-day-${day.weekday}`}
                                className="flex items-center justify-between border-b border-border px-4 py-2.5 text-sm font-semibold"
                            >
                                {day.label}
                                {day.weekday === today ? (
                                    <span className="text-xs font-medium text-primary">
                                        Hari ini
                                    </span>
                                ) : null}
                            </h3>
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
                                                <span className="block text-sm font-medium">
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
        </>
    );
}

StudentSchedule.layout = (page: ReactNode) => (
    <StudentLayout title="Jadwal">{page}</StudentLayout>
);
