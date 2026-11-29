import { Head, router } from '@inertiajs/react';
import { BadgeCheck, BookOpen, ClipboardList, Star } from 'lucide-react';
import type { ReactNode } from 'react';
import QuranReportController from '@/actions/App/Http/Controllers/Admin/QuranReportController';
import { DateInput } from '@/components/app/date-input';
import { EmptyState } from '@/components/app/empty-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import type { Series } from '@/components/charts/chart-card';
import { ChartCard } from '@/components/charts/chart-card';
import { ColumnChart } from '@/components/charts/column-chart';
import { ProgressBars } from '@/components/charts/progress-bars';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { formatDate } from '@/lib/format';

type ReportRow = Record<string, string | number>;

const DEPOSIT_SERIES: Series[] = [
    { key: 'passed', label: 'Lulus', accent: 'teal' },
    { key: 'failed', label: 'Belum lulus', accent: 'orange' },
];

function bucketLabel(key: string, granularity: 'day' | 'month'): string {
    if (granularity === 'day') {
        return String(Number(key.slice(8, 10)));
    }

    return new Date(`${key}-01T00:00:00`).toLocaleDateString('id-ID', {
        month: 'short',
        year: '2-digit',
    });
}

type Props = {
    filters: {
        mode: string;
        unit_id: number | null;
        classroom_id: number | null;
        date_from: string;
        date_to: string;
    };
    summary: {
        deposits: number;
        passed: number;
        avg_score: number;
        pib_scores: number;
        avg_pib: number;
    };
    charts: {
        classrooms: {
            label: string;
            students: number;
            quran_done: number;
            quran_target: number;
            material_done: number;
            material_target: number;
        }[];
        granularity: 'day' | 'month';
        timeline: { key: string; passed: number; failed: number }[];
    };
    rows: {
        data: ReportRow[];
        meta: {
            current_page: number;
            last_page: number;
            per_page: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    units: { id: number; code: string; name: string }[];
    classrooms: { id: number; label: string }[];
};

export default function QuranReportPage({
    filters,
    summary,
    charts,
    rows,
    units,
    classrooms,
}: Props) {
    function visit(next: Partial<Props['filters']> & { page?: number }) {
        const merged = { ...filters, ...next };
        router.get(
            QuranReportController.index.url({
                query: {
                    mode: merged.mode,
                    unit_id: merged.unit_id ?? undefined,
                    classroom_id: merged.classroom_id ?? undefined,
                    date_from: merged.date_from,
                    date_to: merged.date_to,
                    page: next.page ?? 1,
                },
            }),
            {},
            { preserveState: false, replace: true },
        );
    }

    const exportQuery = {
        mode: filters.mode,
        unit_id: filters.unit_id ?? undefined,
        classroom_id: filters.classroom_id ?? undefined,
        date_from: filters.date_from,
        date_to: filters.date_to,
    };

    const targetRows = charts.classrooms.filter((c) => c.quran_target > 0);

    return (
        <>
            <Head title="Laporan hafalan & PIB" />
            <div className="space-y-6">
                <PageHeader
                    icon={BookOpen}
                    accent="violet"
                    title="Laporan hafalan & PIB"
                    description="Progres hafalan per rombel, rekap setoran per guru, dan rekap materi PIB."
                    actions={
                        <ExportButtons
                            pdfHref={QuranReportController.exportPdf.url({
                                query: exportQuery,
                            })}
                            excelHref={QuranReportController.exportExcel.url({
                                query: exportQuery,
                            })}
                        />
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <Select
                        value={filters.mode}
                        onValueChange={(v) => visit({ mode: v })}
                    >
                        <SelectTrigger
                            className="w-[210px]"
                            aria-label="Mode laporan hafalan"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="classroom">
                                Progres per rombel
                            </SelectItem>
                            <SelectItem value="teacher">
                                Setoran per guru
                            </SelectItem>
                            <SelectItem value="pib">
                                Rekap materi PIB
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={
                            filters.unit_id ? String(filters.unit_id) : 'semua'
                        }
                        onValueChange={(v) =>
                            visit({
                                unit_id: v === 'semua' ? null : Number(v),
                                classroom_id: null,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-[160px]"
                            aria-label="Filter unit"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua unit</SelectItem>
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
                                : 'semua'
                        }
                        onValueChange={(v) =>
                            visit({
                                classroom_id: v === 'semua' ? null : Number(v),
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-[180px]"
                            aria-label="Filter rombel"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua rombel</SelectItem>
                            {classrooms.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <DateInput
                        value={filters.date_from}
                        onChange={(e) => {
                            if (/^\d{4}-\d{2}-\d{2}$/.test(e.target.value)) {
                                visit({ date_from: e.target.value });
                            }
                        }}
                        className="w-[160px]"
                        aria-label="Dari tanggal"
                    />
                    <DateInput
                        value={filters.date_to}
                        onChange={(e) => {
                            if (/^\d{4}-\d{2}-\d{2}$/.test(e.target.value)) {
                                visit({ date_to: e.target.value });
                            }
                        }}
                        className="w-[160px]"
                        aria-label="Sampai tanggal"
                    />
                </div>

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    <StatTile
                        label="Total setoran"
                        value={summary.deposits.toLocaleString('id-ID')}
                        icon={BookOpen}
                        accent="blue"
                    />
                    <StatTile
                        label="Setoran lulus"
                        value={summary.passed.toLocaleString('id-ID')}
                        hint={
                            summary.deposits > 0
                                ? `${Math.round((summary.passed / summary.deposits) * 100)}% dari setoran`
                                : undefined
                        }
                        icon={BadgeCheck}
                        accent="teal"
                    />
                    <StatTile
                        label="Rata-rata hafalan"
                        value={summary.avg_score.toLocaleString('id-ID')}
                        icon={Star}
                        accent="amber"
                    />
                    <StatTile
                        label="Penilaian PIB"
                        value={summary.pib_scores.toLocaleString('id-ID')}
                        hint="Tahun ajaran aktif"
                        icon={ClipboardList}
                        accent="magenta"
                    />
                    <StatTile
                        label="Rata-rata PIB"
                        value={summary.avg_pib.toLocaleString('id-ID')}
                        icon={Star}
                        accent="violet"
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-5">
                    <ChartCard
                        className="lg:col-span-2"
                        title="Capaian target hafalan per rombel"
                        description="Ayat target yang sudah dihafal, seluruh siswa rombel, tahun ajaran aktif."
                    >
                        <ProgressBars
                            items={targetRows.map((c) => ({
                                label: c.label,
                                sublabel:
                                    c.material_target > 0
                                        ? `hadits & doa ${Math.round((c.material_done / c.material_target) * 100)}%`
                                        : `${c.students} siswa`,
                                value: c.quran_done,
                                target: c.quran_target,
                            }))}
                            accent="teal"
                            unit="ayat"
                            emptyText="Belum ada target hafalan Al-Qur'an untuk rombel pada filter ini."
                        />
                    </ChartCard>
                    <ChartCard
                        className="lg:col-span-3"
                        title={
                            charts.granularity === 'day'
                                ? 'Setoran per hari'
                                : 'Setoran per bulan'
                        }
                        description={`${formatDate(filters.date_from)} s.d. ${formatDate(filters.date_to)}.`}
                        series={DEPOSIT_SERIES}
                    >
                        <ColumnChart
                            data={charts.timeline.map((t) => ({
                                label: bucketLabel(t.key, charts.granularity),
                                values: { passed: t.passed, failed: t.failed },
                            }))}
                            series={DEPOSIT_SERIES}
                            money={false}
                            ariaLabel="Setoran hafalan lulus dan belum lulus per periode"
                        />
                    </ChartCard>
                </div>

                {rows.data.length === 0 ? (
                    <EmptyState
                        title="Belum ada data hafalan atau PIB"
                        description="Tidak ditemukan setoran hafalan atau nilai PIB pada filter yang dipilih."
                    />
                ) : (
                    <div className="space-y-4">
                        <div className="overflow-x-auto rounded-lg border border-border bg-card shadow-xs">
                            <table className="w-full text-center text-sm">
                                <thead className="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                                    {filters.mode === 'teacher' ? (
                                        <tr>
                                            <th className="px-4 py-2.5">
                                                Guru
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Siswa unik
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Setoran
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Lulus
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Rata-rata
                                            </th>
                                        </tr>
                                    ) : filters.mode === 'pib' ? (
                                        <tr>
                                            <th className="px-4 py-2.5">Bab</th>
                                            <th className="px-4 py-2.5">
                                                Subbab
                                            </th>
                                            <th className="px-4 py-2.5">
                                                Materi
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Siswa
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Rata-rata salah
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Rata-rata nilai
                                            </th>
                                        </tr>
                                    ) : (
                                        <tr>
                                            <th className="px-4 py-2.5">
                                                Rombel
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Siswa
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Setoran
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Lulus
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Rata-rata hafalan
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Nilai PIB
                                            </th>
                                            <th className="px-4 py-2.5 text-center">
                                                Rata-rata PIB
                                            </th>
                                        </tr>
                                    )}
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {rows.data.map((r) =>
                                        filters.mode === 'teacher' ? (
                                            <tr key={r.id}>
                                                <td className="px-4 py-2.5 font-medium">
                                                    {r.teacher_name}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.student_count}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.deposits}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.passed}
                                                </td>
                                                <td className="px-4 py-2.5 text-center font-medium tabular-nums">
                                                    {r.avg_score}
                                                </td>
                                            </tr>
                                        ) : filters.mode === 'pib' ? (
                                            <tr key={r.id}>
                                                <td className="px-4 py-2.5">
                                                    {r.chapter}
                                                </td>
                                                <td className="px-4 py-2.5 text-muted-foreground">
                                                    {r.subchapter}
                                                </td>
                                                <td className="px-4 py-2.5 font-medium">
                                                    {r.material}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.student_count}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.avg_mistakes}
                                                </td>
                                                <td className="px-4 py-2.5 text-center font-medium tabular-nums">
                                                    {r.avg_score}
                                                </td>
                                            </tr>
                                        ) : (
                                            <tr key={r.id}>
                                                <td className="px-4 py-2.5 font-medium">
                                                    {r.unit_code} ·{' '}
                                                    {r.classroom_name}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.student_count}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.deposits}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.passed}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.avg_score}
                                                </td>
                                                <td className="px-4 py-2.5 text-center tabular-nums">
                                                    {r.pib_count}
                                                </td>
                                                <td className="px-4 py-2.5 text-center font-medium tabular-nums">
                                                    {r.avg_pib}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {rows.meta.last_page > 1 ? (
                            <div className="flex items-center justify-between text-xs text-muted-foreground">
                                <span>
                                    Menampilkan {rows.meta.from ?? 0}–
                                    {rows.meta.to ?? 0} dari {rows.meta.total}
                                </span>
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={rows.meta.current_page <= 1}
                                        onClick={() =>
                                            visit({
                                                page:
                                                    rows.meta.current_page - 1,
                                            })
                                        }
                                    >
                                        Sebelumnya
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={
                                            rows.meta.current_page >=
                                            rows.meta.last_page
                                        }
                                        onClick={() =>
                                            visit({
                                                page:
                                                    rows.meta.current_page + 1,
                                            })
                                        }
                                    >
                                        Berikutnya
                                    </Button>
                                </div>
                            </div>
                        ) : null}
                    </div>
                )}
            </div>
        </>
    );
}

QuranReportPage.layout = (page: ReactNode) => (
    <StaffLayout
        breadcrumbs={[
            { title: 'Laporan', href: '#' },
            {
                title: 'Laporan hafalan & PIB',
                href: QuranReportController.index.url(),
            },
        ]}
    >
        {page}
    </StaffLayout>
);
