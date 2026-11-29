import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import OperationalReportController from '@/actions/App/Http/Controllers/Admin/OperationalReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type SubjectCol = { id: number; code: string; name: string };

type LedgerRow = {
    student_id: number;
    nis: string;
    name: string;
    classroom_name: string;
    scores: Record<number, number | null>;
    average: number | null;
    rapor_published: boolean;
};

type Props = {
    rows: LedgerRow[];
    subjects: SubjectCol[];
    units: { id: number; code: string; name: string }[];
    classrooms: { id: number; unit_id: number; name: string }[];
    activeYearName: string;
    filters: {
        unit_id: number | null;
        classroom_id: number | null;
        semester: string;
    };
};

const ALL_VALUE = 'semua';

export default function LedgerReport({
    rows,
    subjects,
    units,
    classrooms,
    activeYearName,
    filters,
}: Props) {
    const applyFilters = (next: {
        unit_id?: number | null;
        classroom_id?: number | null;
        semester?: string;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextClass =
            next.classroom_id !== undefined
                ? next.classroom_id
                : filters.classroom_id;
        const nextSemester = next.semester ?? filters.semester;

        router.get(
            OperationalReportController.ledger.url(),
            {
                unit_id: nextUnit ?? undefined,
                classroom_id: nextClass ?? undefined,
                semester: nextSemester,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<LedgerRow>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {row.nis} · {row.classroom_name}
                    </div>
                </div>
            ),
        },
        ...subjects.map((sub): DataTableColumn<LedgerRow> => ({
            key: `sub-${sub.id}`,
            label: sub.code,
            align: 'center',
            className: 'tabular-nums',
            render: (row) =>
                row.scores[sub.id] !== null &&
                row.scores[sub.id] !== undefined ? (
                    row.scores[sub.id]
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        })),
        {
            key: 'average',
            label: 'Rata-rata',
            align: 'center',
            className: 'font-semibold tabular-nums',
            render: (row) =>
                row.average !== null ? (
                    row.average
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        {
            key: 'rapor',
            label: 'E-Rapor',
            align: 'center',
            render: (row) =>
                row.rapor_published ? (
                    <StatusBadge variant="success">Terbit</StatusBadge>
                ) : (
                    <StatusBadge variant="muted">Belum</StatusBadge>
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Leger Nilai',
                    href: OperationalReportController.ledger.url(),
                },
            ]}
        >
            <Head title="Leger Nilai" />

            <div className="space-y-6">
                <PageHeader
                    title="Leger Nilai"
                    description={`Rekap nilai ujian per mata pelajaran dan status E-Rapor (${activeYearName}).`}
                    actions={<ExportButtons current />}
                />

                <div className="flex flex-wrap items-center gap-3">
                    <Select
                        value={
                            filters.unit_id
                                ? String(filters.unit_id)
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                unit_id:
                                    value === ALL_VALUE ? null : Number(value),
                                classroom_id: null,
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua unit" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua unit
                            </SelectItem>
                            {units.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.code} — {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={
                            filters.classroom_id
                                ? String(filters.classroom_id)
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                classroom_id:
                                    value === ALL_VALUE ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="Semua rombel" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua rombel
                            </SelectItem>
                            {classrooms.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.semester}
                        onValueChange={(value) =>
                            applyFilters({ semester: value })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="1">Semester 1</SelectItem>
                            <SelectItem value="2">Semester 2</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(row) => row.student_id}
                    empty={{
                        title: 'Belum ada data siswa',
                        description:
                            'Pilih unit atau rombel untuk melihat leger nilai siswa.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

LedgerReport.layout = (page: ReactNode) => page;
