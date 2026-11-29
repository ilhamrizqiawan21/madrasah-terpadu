import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LessonScheduleController from '@/actions/App/Http/Controllers/Admin/LessonScheduleController';
import { EmptyState } from '@/components/app/empty-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes/admin';

type Lesson = {
    period: string;
    starts_at: string;
    ends_at: string;
    subject: string;
    classroom: string;
    unit: string;
    room: string | null;
};

type Props = {
    days: { weekday: number; label: string; lessons: Lesson[] }[];
    totalLessons: number;
    today: number;
};

const dot = (t: string): string => t.replace(':', '.');

export default function MySchedule({ days, totalLessons, today }: Props) {
    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Jadwal Mengajar Saya',
                    href: LessonScheduleController.mine(),
                },
            ]}
        >
            <Head title="Jadwal Mengajar Saya" />

            <div className="space-y-4">
                <PageHeader
                    title="Jadwal Mengajar Saya"
                    description={`${totalLessons} jam pelajaran per pekan di tahun ajaran aktif. Perubahan jadwal diatur admin di menu Jadwal Pelajaran.`}
                    actions={<ExportButtons current />}
                />

                {totalLessons === 0 ? (
                    <EmptyState
                        title="Belum ada jadwal mengajar"
                        description="Admin belum menempatkan Anda di jadwal pelajaran mingguan. Hubungi admin sekolah bila jadwal Anda seharusnya sudah ada."
                    />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {days.map((day) => (
                            <section
                                key={day.weekday}
                                aria-label={day.label}
                                className={cn(
                                    'overflow-hidden rounded-xl border bg-card shadow-xs',
                                    day.weekday === today
                                        ? 'border-primary/50'
                                        : 'border-border',
                                )}
                            >
                                <header className="flex items-center justify-between border-b border-border bg-muted/60 px-4 py-2.5">
                                    <h2 className="text-sm font-semibold">
                                        {day.label}
                                    </h2>
                                    {day.weekday === today && (
                                        <span className="text-xs font-medium text-primary">
                                            Hari ini
                                        </span>
                                    )}
                                </header>
                                {day.lessons.length === 0 ? (
                                    <p className="px-4 py-3 text-sm text-muted-foreground">
                                        Tidak ada jam mengajar.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-border">
                                        {day.lessons.map((l, i) => (
                                            <li
                                                key={i}
                                                className="grid grid-cols-[6.5rem_1fr] gap-3 px-4 py-2.5 text-sm"
                                            >
                                                <span className="text-muted-foreground tabular-nums">
                                                    {dot(l.starts_at)}–
                                                    {dot(l.ends_at)}
                                                </span>
                                                <span>
                                                    <span className="font-medium">
                                                        {l.subject}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {l.unit} · {l.classroom}
                                                        {l.room &&
                                                            ` · ${l.room}`}
                                                    </span>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}

MySchedule.layout = (page: ReactNode) => page;
