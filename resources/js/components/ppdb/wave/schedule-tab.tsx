import { Link } from '@inertiajs/react';
import SchoolCalendarController from '@/actions/App/Http/Controllers/Admin/SchoolCalendarController';
import PpdbSelectionScheduleController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionScheduleController';
import { Panel } from '@/components/ppdb/wave/panel';
import { Button } from '@/components/ui/button';

export type InterviewSchedule = {
    hours: Record<number, string[]>;
    duration_minutes: number;
    capacity: number;
    window_days: number;
};

const weekdays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Ahad'];

export function ScheduleTab({
    waveId,
    interview,
    canViewSchoolCalendar,
}: {
    waveId: number;
    interview: InterviewSchedule;
    canViewSchoolCalendar: boolean;
}) {
    return (
        <Panel
            title="Jadwal wawancara otomatis"
            description={`Pendaftar dapat memilih jadwal selama ${interview.window_days} hari kerja, mulai sehari setelah formulir lunas.`}
            action={
                <Button asChild variant="outline">
                    <Link
                        href={PpdbSelectionScheduleController.index.url({
                            query: { wave: waveId },
                        })}
                    >
                        Lihat jadwal seleksi
                    </Link>
                </Button>
            }
        >
            <div className="space-y-3">
                <dl className="space-y-2 text-sm">
                    {Object.entries(interview.hours).map(([day, hours]) => (
                        <div
                            key={day}
                            className="grid grid-cols-[5rem_1fr] gap-2"
                        >
                            <dt className="font-medium">
                                {weekdays[Number(day) - 1]}
                            </dt>
                            <dd className="tabular-nums">
                                {hours
                                    .map((time) => time.replace(':', '.'))
                                    .join(', ')}{' '}
                                WITA
                            </dd>
                        </div>
                    ))}
                </dl>
                <p className="text-sm text-muted-foreground">
                    Setiap sesi berlangsung {interview.duration_minutes} menit
                    untuk maksimal {interview.capacity} peserta.
                </p>
                <p className="text-sm text-muted-foreground">
                    Hari libur sekolah dilewati.
                    {canViewSchoolCalendar && (
                        <>
                            {' '}
                            <Link
                                href={SchoolCalendarController.index.url()}
                                className="font-medium text-primary underline underline-offset-2"
                            >
                                Buka Kalender Sekolah
                            </Link>
                        </>
                    )}
                </p>
            </div>
        </Panel>
    );
}
