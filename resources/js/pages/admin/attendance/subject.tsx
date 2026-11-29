import { Head, router, useForm } from '@inertiajs/react';
import { CheckCheck, Save } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect } from 'react';
import SubjectAttendanceController from '@/actions/App/Http/Controllers/Admin/SubjectAttendanceController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type AttendanceRow = {
    student_id: number;
    nis: string;
    name: string;
    status: string;
    notes: string;
    lesson_period_id: number | null;
    recorded: boolean;
};

type Props = {
    rows: AttendanceRow[];
    classrooms: { id: number; label: string }[];
    subjects: { id: number; label: string }[];
    lessonPeriods: { id: number; label: string }[];
    statuses: { value: string; label: string }[];
    filters: {
        classroom_id: number | null;
        subject_id: number | null;
        lesson_period_id: number | null;
        date: string;
    };
    canManage: boolean;
};

const NONE_PERIOD = 'none';

export default function SubjectAttendanceIndex({
    rows,
    classrooms,
    subjects,
    lessonPeriods,
    statuses,
    filters,
    canManage,
}: Props) {
    const form = useForm({
        classroom_id: filters.classroom_id ?? 0,
        subject_id: filters.subject_id ?? 0,
        lesson_period_id: filters.lesson_period_id
            ? String(filters.lesson_period_id)
            : NONE_PERIOD,
        attendance_date: filters.date,
        entries: rows.map((r) => ({
            student_id: r.student_id,
            status: r.status,
            notes: r.notes,
        })),
    });

    useEffect(() => {
        form.setData({
            classroom_id: filters.classroom_id ?? 0,
            subject_id: filters.subject_id ?? 0,
            lesson_period_id: filters.lesson_period_id
                ? String(filters.lesson_period_id)
                : NONE_PERIOD,
            attendance_date: filters.date,
            entries: rows.map((r) => ({
                student_id: r.student_id,
                status: r.status,
                notes: r.notes,
            })),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [rows, filters.classroom_id, filters.subject_id, filters.date]);

    const changeFilter = (next: {
        classroom_id?: number;
        subject_id?: number;
        date?: string;
    }): void => {
        router.get(
            SubjectAttendanceController.index.url({
                query: {
                    classroom_id:
                        next.classroom_id ?? filters.classroom_id ?? undefined,
                    subject_id:
                        next.subject_id ?? filters.subject_id ?? undefined,
                    date: next.date ?? filters.date,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const updateEntry = (
        studentId: number,
        patch: { status?: string; notes?: string },
    ): void => {
        form.setData(
            'entries',
            form.data.entries.map((e) =>
                e.student_id === studentId ? { ...e, ...patch } : e,
            ),
        );
    };

    const markAllPresent = (): void => {
        form.setData(
            'entries',
            form.data.entries.map((e) => ({ ...e, status: 'present' })),
        );
    };

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            lesson_period_id:
                data.lesson_period_id === NONE_PERIOD
                    ? null
                    : Number(data.lesson_period_id),
        }));
        form.post(SubjectAttendanceController.store.url(), {
            preserveScroll: true,
        });
    };

    const entryMap = new Map(form.data.entries.map((e) => [e.student_id, e]));

    const columns: DataTableColumn<AttendanceRow>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        NIS {row.nis}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status Kehadiran',
            render: (row) => {
                const entry = entryMap.get(row.student_id);
                const val = entry?.status ?? row.status;

                return canManage ? (
                    <Select
                        value={val}
                        onValueChange={(v) =>
                            updateEntry(row.student_id, { status: v })
                        }
                    >
                        <SelectTrigger
                            className="w-36"
                            aria-label={`Status ${row.name}`}
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {statuses.map((s) => (
                                <SelectItem key={s.value} value={s.value}>
                                    {s.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                ) : (
                    <StatusBadge variant="muted">
                        {statuses.find((s) => s.value === val)?.label ?? val}
                    </StatusBadge>
                );
            },
        },
        {
            key: 'notes',
            label: 'Catatan',
            render: (row) => {
                const entry = entryMap.get(row.student_id);

                return canManage ? (
                    <Input
                        value={entry?.notes ?? ''}
                        onChange={(e) =>
                            updateEntry(row.student_id, {
                                notes: e.target.value,
                            })
                        }
                        placeholder="Catatan opsional"
                        aria-label={`Catatan ${row.name}`}
                    />
                ) : (
                    <span className="text-sm text-muted-foreground">
                        {row.notes || '—'}
                    </span>
                );
            },
        },
        {
            key: 'recorded',
            label: 'Tercatat',
            className: 'hidden @3xl:table-cell',
            render: (row) => (
                <StatusBadge variant={row.recorded ? 'success' : 'muted'}>
                    {row.recorded ? 'Sudah disimpan' : 'Belum disimpan'}
                </StatusBadge>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Absensi per Mapel',
                    href: SubjectAttendanceController.index.url(),
                },
            ]}
        >
            <Head title="Absensi per Mapel" />

            <form onSubmit={submit} className="space-y-6">
                <PageHeader
                    title="Absensi per Mapel"
                    description="Catat kehadiran siswa per rombel, mata pelajaran, dan jam pelajaran."
                    actions={
                        <>
                            <ExportButtons current />
                            {canManage && rows.length > 0 ? (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={markAllPresent}
                                    >
                                        <CheckCheck className="size-4" />
                                        Semua hadir
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={
                                            form.processing ||
                                            !filters.classroom_id ||
                                            !filters.subject_id
                                        }
                                    >
                                        <Save className="size-4" />
                                        Simpan presensi
                                    </Button>
                                </div>
                            ) : undefined}
                        </>
                    }
                />

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="space-y-2">
                        <Label htmlFor="sa-classroom">Rombel</Label>
                        <Select
                            value={
                                filters.classroom_id
                                    ? String(filters.classroom_id)
                                    : ''
                            }
                            onValueChange={(v) =>
                                changeFilter({ classroom_id: Number(v) })
                            }
                        >
                            <SelectTrigger id="sa-classroom">
                                <SelectValue placeholder="Pilih rombel" />
                            </SelectTrigger>
                            <SelectContent>
                                {classrooms.map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="sa-subject">Mata pelajaran</Label>
                        <Select
                            value={
                                filters.subject_id
                                    ? String(filters.subject_id)
                                    : ''
                            }
                            onValueChange={(v) =>
                                changeFilter({ subject_id: Number(v) })
                            }
                        >
                            <SelectTrigger id="sa-subject">
                                <SelectValue placeholder="Pilih mapel" />
                            </SelectTrigger>
                            <SelectContent>
                                {subjects.map((s) => (
                                    <SelectItem key={s.id} value={String(s.id)}>
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="sa-date">Tanggal</Label>
                        <DateInput
                            id="sa-date"
                            value={filters.date}
                            onChange={(e) =>
                                changeFilter({ date: e.target.value })
                            }
                        />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="sa-period">
                            Jam pelajaran (opsional)
                        </Label>
                        <Select
                            value={form.data.lesson_period_id}
                            onValueChange={(v) =>
                                form.setData('lesson_period_id', v)
                            }
                            disabled={!canManage}
                        >
                            <SelectTrigger id="sa-period">
                                <SelectValue placeholder="Pilih jam pelajaran" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE_PERIOD}>
                                    Tidak ditentukan
                                </SelectItem>
                                {lessonPeriods.map((p) => (
                                    <SelectItem key={p.id} value={String(p.id)}>
                                        {p.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(row) => row.student_id}
                    empty={{
                        title: 'Belum ada siswa di rombel ini',
                        description:
                            'Pilih rombel yang memiliki siswa aktif untuk mencatat kehadiran per mapel.',
                    }}
                />
            </form>
        </StaffLayout>
    );
}

SubjectAttendanceIndex.layout = (page: ReactNode) => page;
