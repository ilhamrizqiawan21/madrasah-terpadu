import { Head, router } from '@inertiajs/react';
import {
    ClipboardCheck,
    Sigma,
    TrendingDown,
    TrendingUp,
    Users,
} from 'lucide-react';
import CbtOverviewController from '@/actions/App/Http/Controllers/Admin/CbtOverviewController';
import CbtResultController from '@/actions/App/Http/Controllers/Admin/CbtResultController';
import AdminDashboardController from '@/actions/App/Http/Controllers/Admin/DashboardController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import type { Series } from '@/components/charts/chart-card';
import { ChartCard } from '@/components/charts/chart-card';
import { ColumnChart } from '@/components/charts/column-chart';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { formatNumber } from '@/lib/format';

type ResultRow = {
    session_id: number;
    nis: string;
    name: string;
    classroom: string;
    status_label: string;
    auto_points: number;
    essay_points: number | null;
    max_points: number;
    score: number | null;
};

type ClassroomOption = { id: number; name: string };
type ExamOption = { id: number; title: string; subject: string };

const COUNT_SERIES: Series[] = [
    { key: 'count', label: 'Peserta', accent: 'blue' },
];
const AVG_SERIES: Series[] = [
    { key: 'avg', label: 'Rata-rata', accent: 'teal' },
];

type Props = {
    exam: { id: number; title: string; subject: string } | null;
    filters: { classroom_id: number | null };
    examOptions?: ExamOption[];
    classroomOptions: ClassroomOption[];
    results: ResultRow[];
};

export default function CbtResultsIndex({
    exam,
    filters,
    examOptions = [],
    classroomOptions,
    results,
}: Props) {
    const changeExam = (value: string): void => {
        router.visit(CbtResultController.index.url(Number(value)));
    };

    const changeClassroom = (value: string): void => {
        if (!exam) {
            return;
        }
        const params = value === 'all' ? {} : { classroom_id: Number(value) };

        router.get(CbtResultController.index.url(exam.id), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const scores = results
        .map((r) => r.score)
        .filter((v): v is number => v !== null);
    const pending = results.length - scores.length;
    const average =
        scores.length > 0
            ? Math.round(
                  (scores.reduce((sum, v) => sum + v, 0) / scores.length) * 10,
              ) / 10
            : null;
    // Rentang 10 poin; nilai 100 masuk rentang terakhir.
    const histogram = Array.from({ length: 10 }, (_, i) => ({
        label: i === 9 ? '90–100' : `${i * 10}–${i * 10 + 9}`,
        values: {
            count: scores.filter((v) => Math.min(9, Math.floor(v / 10)) === i)
                .length,
        },
    }));
    const classroomScores = new Map<string, number[]>();
    for (const r of results) {
        if (r.score !== null) {
            classroomScores.set(r.classroom, [
                ...(classroomScores.get(r.classroom) ?? []),
                r.score,
            ]);
        }
    }
    const byClassroom = [...classroomScores.entries()]
        .sort(([a], [b]) => a.localeCompare(b, 'id', { numeric: true }))
        .map(([label, list]) => ({
            label,
            values: {
                avg:
                    Math.round(
                        (list.reduce((sum, v) => sum + v, 0) / list.length) *
                            10,
                    ) / 10,
            },
        }));

    const exportHref = exam
        ? CbtResultController.export.url(exam.id, {
              query:
                  filters.classroom_id !== null
                      ? { classroom_id: filters.classroom_id }
                      : undefined,
          })
        : undefined;
    const exportPdfHref = exam
        ? CbtResultController.exportPdf.url(exam.id, {
              query:
                  filters.classroom_id !== null
                      ? { classroom_id: filters.classroom_id }
                      : undefined,
          })
        : undefined;

    const columns: DataTableColumn<ResultRow>[] = [
        {
            key: 'nis',
            label: 'NIS',
            render: (row) => (
                <span className="font-mono text-xs tabular-nums">
                    {row.nis}
                </span>
            ),
        },
        {
            key: 'name',
            label: 'Nama siswa',
            render: (row) => <span className="font-medium">{row.name}</span>,
        },
        {
            key: 'classroom',
            label: 'Rombel',
            render: (row) => row.classroom,
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) => (
                <StatusBadge
                    variant={row.score !== null ? 'success' : 'warning'}
                >
                    {row.status_label}
                </StatusBadge>
            ),
        },
        {
            key: 'auto_points',
            label: 'Poin otomatis',
            align: 'right',
            render: (row) => (
                <span className="tabular-nums">{row.auto_points}</span>
            ),
        },
        {
            key: 'essay_points',
            label: 'Poin essay',
            align: 'right',
            render: (row) => (
                <span className="tabular-nums">
                    {row.essay_points !== null ? row.essay_points : '—'}
                </span>
            ),
        },
        {
            key: 'score',
            label: 'Nilai akhir',
            align: 'right',
            render: (row) => (
                <span className="font-semibold tabular-nums">
                    {row.score !== null ? row.score : '—'}
                </span>
            ),
        },
    ];

    if (!exam) {
        return (
            <StaffLayout
                breadcrumbs={[
                    { title: 'Beranda', href: AdminDashboardController.url() },
                    {
                        title: 'Hasil ujian',
                        href: CbtOverviewController.results.url(),
                    },
                ]}
            >
                <Head title="Hasil ujian" />
                <div className="space-y-6">
                    <PageHeader
                        icon={ClipboardCheck}
                        accent="magenta"
                        title="Hasil ujian"
                        description="Rekap nilai peserta ujian CBT."
                    />
                    <EmptyState
                        title="Belum ada ujian"
                        description="Buat jadwal ujian terlebih dahulu untuk melihat hasil ujian."
                    />
                </div>
            </StaffLayout>
        );
    }

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: AdminDashboardController.url() },
                {
                    title: 'Hasil ujian',
                    href: CbtOverviewController.results.url(),
                },
                {
                    title: exam.title,
                    href: CbtResultController.index.url(exam.id),
                },
            ]}
        >
            <Head title={`Hasil — ${exam.title}`} />

            <div className="space-y-6">
                <PageHeader
                    icon={ClipboardCheck}
                    accent="magenta"
                    title={`Hasil ujian — ${exam.title}`}
                    description={`${exam.subject} · ${results.length} peserta`}
                    actions={
                        <ExportButtons
                            pdfHref={exportPdfHref}
                            excelHref={exportHref}
                        />
                    }
                />

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatTile
                        label="Sudah dinilai"
                        value={`${scores.length} / ${results.length}`}
                        hint={
                            pending > 0
                                ? `${pending} belum ada nilai akhir`
                                : 'Semua peserta sudah dinilai'
                        }
                        icon={Users}
                        accent="blue"
                    />
                    <StatTile
                        label="Rata-rata"
                        value={average !== null ? formatNumber(average) : '—'}
                        icon={Sigma}
                        accent="teal"
                    />
                    <StatTile
                        label="Tertinggi"
                        value={scores.length > 0 ? Math.max(...scores) : '—'}
                        icon={TrendingUp}
                        accent="amber"
                    />
                    <StatTile
                        label="Terendah"
                        value={scores.length > 0 ? Math.min(...scores) : '—'}
                        icon={TrendingDown}
                        accent="orange"
                    />
                </div>

                {scores.length > 0 && (
                    <div className="grid gap-4 lg:grid-cols-5">
                        <ChartCard
                            className={
                                byClassroom.length > 1
                                    ? 'lg:col-span-3'
                                    : 'lg:col-span-5'
                            }
                            title="Sebaran nilai"
                            description="Jumlah peserta per rentang nilai akhir."
                        >
                            <ColumnChart
                                data={histogram}
                                series={COUNT_SERIES}
                                money={false}
                                height={200}
                                ariaLabel="Sebaran nilai akhir peserta per rentang 10 poin"
                            />
                        </ChartCard>
                        {byClassroom.length > 1 && (
                            <ChartCard
                                className="lg:col-span-2"
                                title="Rata-rata per rombel"
                                description="Peserta yang sudah dinilai."
                            >
                                <ColumnChart
                                    data={byClassroom}
                                    series={AVG_SERIES}
                                    money={false}
                                    height={200}
                                    ariaLabel="Rata-rata nilai akhir per rombel"
                                />
                            </ChartCard>
                        )}
                    </div>
                )}

                <div className="flex flex-wrap items-center gap-3">
                    {examOptions.length > 0 && (
                        <Select
                            value={String(exam.id)}
                            onValueChange={changeExam}
                        >
                            <SelectTrigger
                                className="w-full sm:w-80"
                                aria-label="Pilih ujian"
                            >
                                <SelectValue placeholder="Pilih ujian" />
                            </SelectTrigger>
                            <SelectContent>
                                {examOptions.map((opt) => (
                                    <SelectItem
                                        key={opt.id}
                                        value={String(opt.id)}
                                    >
                                        {opt.title} ({opt.subject})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    <Select
                        value={
                            filters.classroom_id !== null
                                ? String(filters.classroom_id)
                                : 'all'
                        }
                        onValueChange={changeClassroom}
                    >
                        <SelectTrigger
                            className="w-full sm:w-52"
                            aria-label="Filter rombel"
                        >
                            <SelectValue placeholder="Semua rombel" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua rombel</SelectItem>
                            {classroomOptions.map((opt) => (
                                <SelectItem key={opt.id} value={String(opt.id)}>
                                    {opt.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={results}
                    rowKey={(row) => row.session_id}
                    empty={{
                        title: 'Belum ada hasil ujian',
                        description:
                            'Hasil akan muncul setelah siswa menyelesaikan ujian atau sesi ditutup.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}
