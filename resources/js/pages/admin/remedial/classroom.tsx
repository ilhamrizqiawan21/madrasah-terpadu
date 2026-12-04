import { Head, router } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import ReportRemedialReportController from '@/actions/App/Http/Controllers/Admin/ReportRemedialReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FilterSelect } from '@/components/app/filter-select';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import StaffLayout from '@/layouts/staff-layout';
import { formatDate } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Row = {
    participant_id: number;
    student_name: string;
    nis: string;
    subject: string;
    component_label: string;
    method_label: string;
    attempt: number;
    original_score: string | null;
    applied_score: string | null;
    kktp: number;
    status: string;
    status_label: string;
    scheduled_on: string | null;
};

type Props = {
    classrooms: { value: string; label: string }[];
    selectedClassroomId: number | null;
    term: string;
    unscoredCount: number;
    rows: Row[];
};

export default function RemedialClassroom({
    classrooms,
    selectedClassroomId,
    term,
    unscoredCount,
    rows,
}: Props) {
    const visit = (next: { classroom_id?: number | null; term?: string }) => {
        router.get(
            ReportRemedialReportController.classroom.url(),
            Object.fromEntries(
                Object.entries({
                    classroom_id:
                        next.classroom_id !== undefined
                            ? next.classroom_id
                            : selectedClassroomId,
                    term: next.term ?? term,
                }).filter(([, v]) => v !== null && v !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.student_name}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {r.nis}
                    </div>
                </div>
            ),
        },
        {
            key: 'subject',
            label: 'Mapel & Komponen',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.subject}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.component_label} · {r.method_label} (Ke-{r.attempt})
                    </div>
                </div>
            ),
        },
        {
            key: 'scores',
            label: 'Asli / Dipakai (KKTP)',
            align: 'right',
            className: 'tabular-nums',
            render: (r) =>
                `${r.original_score ?? '—'} → ${r.applied_score ?? '—'} (KKTP ${r.kktp})`,
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) => (
                <div className="space-y-0.5">
                    <StatusBadge
                        variant={
                            r.status === 'dinilai'
                                ? 'success'
                                : r.status === 'tidak_hadir'
                                  ? 'destructive'
                                  : 'attention'
                        }
                    >
                        {r.status_label}
                    </StatusBadge>
                    {r.scheduled_on ? (
                        <div className="text-xs text-muted-foreground">
                            {formatDate(r.scheduled_on)}
                        </div>
                    ) : null}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Remedial Kelas',
                    href: ReportRemedialReportController.classroom(),
                },
            ]}
        >
            <Head title="Remedial Kelas" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Remedial Kelas"
                    description="Pantau siswa perwalian yang mengikuti remedial per mata pelajaran sebelum mengunci rapor kelas."
                />

                {unscoredCount > 0 ? (
                    <div className="flex items-start gap-2.5 rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm">
                        <AlertCircle className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                        <p>
                            Masih ada{' '}
                            <strong className="tabular-nums">
                                {unscoredCount}
                            </strong>{' '}
                            peserta remedial yang belum dinilai pada rombel ini
                            (tidak memblokir penguncian rapor).
                        </p>
                    </div>
                ) : null}

                <div className="flex flex-wrap items-center gap-2">
                    <FilterSelect
                        label="Rombel"
                        all=""
                        value={
                            selectedClassroomId
                                ? String(selectedClassroomId)
                                : ''
                        }
                        options={classrooms}
                        onChange={(v) =>
                            visit({ classroom_id: v ? Number(v) : null })
                        }
                    />
                    <FilterSelect
                        label="Jenis rapor"
                        all=""
                        value={term}
                        options={[
                            { value: 'mid', label: 'STS' },
                            { value: 'final', label: 'SAS/SAT' },
                        ]}
                        onChange={(v) => visit({ term: v || 'mid' })}
                    />
                </div>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.participant_id}
                    empty={{
                        title: 'Tidak ada data remedial',
                        description:
                            'Belum ada peserta remedial untuk rombel dan jenis rapor terpilih.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

RemedialClassroom.layout = (page: ReactNode) => page;
