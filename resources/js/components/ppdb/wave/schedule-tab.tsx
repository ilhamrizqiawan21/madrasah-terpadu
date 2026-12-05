import { Link } from '@inertiajs/react';
import { useState } from 'react';
import PpdbSelectionScheduleController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionScheduleController';
import SchoolCalendarController from '@/actions/App/Http/Controllers/Admin/SchoolCalendarController';
import type { InterviewSettings } from '@/components/ppdb/interview-settings';
import {
    InterviewSettingsDialog,
    InterviewSettingsSummary,
} from '@/components/ppdb/interview-settings';
import { Panel } from '@/components/ppdb/wave/panel';
import { Button } from '@/components/ui/button';

export type InterviewSchedule = InterviewSettings;

export function ScheduleTab({
    waveId,
    interview,
    canEdit,
    canViewSchoolCalendar,
}: {
    waveId: number;
    interview: InterviewSchedule;
    canEdit: boolean;
    canViewSchoolCalendar: boolean;
}) {
    const [editing, setEditing] = useState(false);

    return (
        <Panel
            title="Jadwal wawancara otomatis"
            description={`Pendaftar memilih jadwal selama ${interview.window_days} hari kerja, mulai sehari setelah formulir lunas.`}
            action={
                <div className="flex flex-wrap gap-2">
                    {canEdit && (
                        <Button type="button" onClick={() => setEditing(true)}>
                            Ubah pengaturan
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link
                            href={PpdbSelectionScheduleController.index.url({
                                query: { wave: waveId },
                            })}
                        >
                            Buka Dashboard PPDB
                        </Link>
                    </Button>
                </div>
            }
        >
            <div className="space-y-3">
                <InterviewSettingsSummary settings={interview} />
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
            {canEdit && (
                <InterviewSettingsDialog
                    waveId={waveId}
                    settings={interview}
                    open={editing}
                    onOpenChange={setEditing}
                />
            )}
        </Panel>
    );
}
