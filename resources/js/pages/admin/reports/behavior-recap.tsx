import { Head, router } from '@inertiajs/react';
import { AlertTriangle, Award, ShieldAlert, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import BehaviorMonthlyRecapController from '@/actions/App/Http/Controllers/Admin/BehaviorMonthlyRecapController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ErrorState } from '@/components/app/error-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { MonthInput } from '@/components/app/month-input';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { formatNumber } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type RecapRow = {
    student_id: number;
    nis: string;
    name: string;
    unit_code: string;
    classroom_name: string;
    ringan_count: number;
    ringan_points: number;
    sedang_count: number;
    sedang_points: number;
    berat_count: number;
    berat_points: number;
    violation_count: number;
    violation_points: number;
    merit_count: number;
    merit_points: number;
    prev_violation_points: number;
    violation_diff: number;
};

type AttentionItem = {
    student_id: number;
    nis: string;
    name: string;
    classroom_name: string;
    violation_count: number;
    violation_points: number;
    berat_count: number;
    sedang_count: number;
    violation_diff: number;
};

type Props = {
    filters: {
        month: string;
        unit_id: string;
        classroom_id: string;
    };
    monthLabel: string;
    summary: {
        students: number;
        violation_count: number;
        violation_points: number;
        ringan_count: number;
        sedang_count: number;
        berat_count: number;
        merit_count: number;
        merit_points: number;
    };
    attention: AttentionItem[];
    rows: PaginatedResource<RecapRow>;
    units: { id: number; code: string; name: string }[];
    classrooms: { id: number; label: string }[];
    canFilterUnit: boolean;
};

const ALL = 'semua';

function formatDiff(diff: number): {
    text: string;
    variant: 'destructive' | 'success' | 'muted';
} {
    if (diff > 0) {
        return { text: `+${formatNumber(diff)}`, variant: 'destructive' };
    }
    if (diff < 0) {
        return { text: formatNumber(diff), variant: 'success' };
    }

    return { text: '0', variant: 'muted' };
}

export default function BehaviorMonthlyRecapPage({
    filters,
    monthLabel,
    summary,
    attention,
    rows,
    units,
    classrooms,
    canFilterUnit,
}: Props) {
    const [loading, setLoading] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);

    function visitFilters(next: Partial<Props['filters']>, page?: number) {
        const merged = { ...filters, ...next };
        router.get(
            BehaviorMonthlyRecapController.index.url({
                query: {
                    month: merged.month || undefined,
                    unit_id: merged.unit_id || undefined,
                    classroom_id: merged.classroom_id || undefined,
                    page: page && page > 1 ? page : undefined,
                },
            }),
            {},
            {
                preserveState: true,
                replace: true,
                onStart: () => {
                    setLoading(true);
                    setLoadFailed(false);
                },
                onFinish: () => setLoading(false),
                onError: () => setLoadFailed(true),
            },
        );
    }

    const exportQuery = {
        month: filters.month || undefined,
        unit_id: filters.unit_id || undefined,
        classroom_id: filters.classroom_id || undefined,
    };

    const columns: DataTableColumn<RecapRow>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.nis} · {row.classroom_name}
                    </div>
                </div>
            ),
        },
        {
            key: 'ringan',
            label: 'Ringan',
            align: 'center',
            render: (row) => (
                <span className="text-sm tabular-nums">
                    {row.ringan_count} ({row.ringan_points} pt)
                </span>
            ),
        },
        {
            key: 'sedang',
            label: 'Sedang',
            align: 'center',
            render: (row) => (
                <span className="text-sm tabular-nums">
                    {row.sedang_count} ({row.sedang_points} pt)
                </span>
            ),
        },
        {
            key: 'berat',
            label: 'Berat',
            align: 'center',
            render: (row) => (
                <span className="text-sm tabular-nums">
                    {row.berat_count} ({row.berat_points} pt)
                </span>
            ),
        },
        {
            key: 'violation_points',
            label: 'Total Pelanggaran',
            align: 'right',
            render: (row) => (
                <span className="font-medium text-destructive tabular-nums">
                    {formatNumber(row.violation_points)}
                </span>
            ),
        },
        {
            key: 'merit_points',
            label: 'Kebaikan & Prestasi',
            align: 'right',
            render: (row) => (
                <span className="font-medium text-primary tabular-nums">
                    {formatNumber(row.merit_points)}
                </span>
            ),
        },
        {
            key: 'diff',
            label: 'Selisih Bulan Lalu',
            align: 'center',
            render: (row) => {
                const d = formatDiff(row.violation_diff);

                return <StatusBadge variant={d.variant}>{d.text}</StatusBadge>;
            },
        },
    ];

    return (
        <>
            <Head title="Rekap Bulanan Adab" />

            <div className="space-y-6">
                <PageHeader
                    title="Rekap Bulanan Adab"
                    description={`Rekap pelanggaran per tingkat keparahan dan kebaikan siswa bulan ${monthLabel}. Memakai rombel tahun ajaran aktif.`}
                    actions={
                        <ExportButtons
                            pdfHref={BehaviorMonthlyRecapController.exportPdf.url(
                                { query: exportQuery },
                            )}
                            excelHref={BehaviorMonthlyRecapController.exportExcel.url(
                                { query: exportQuery },
                            )}
                        />
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <div className="w-[180px]">
                        <MonthInput
                            value={filters.month}
                            onChange={(e) =>
                                visitFilters({
                                    month: e.target.value || filters.month,
                                })
                            }
                            aria-label="Pilih bulan rekap"
                        />
                    </div>

                    {canFilterUnit ? (
                        <Select
                            value={filters.unit_id || ALL}
                            onValueChange={(value) =>
                                visitFilters({
                                    unit_id: value === ALL ? '' : value,
                                    classroom_id: '',
                                })
                            }
                        >
                            <SelectTrigger
                                className="w-[180px]"
                                aria-label="Filter unit"
                            >
                                <SelectValue placeholder="Semua unit" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Semua unit</SelectItem>
                                {units.map((u) => (
                                    <SelectItem key={u.id} value={String(u.id)}>
                                        {u.code} — {u.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    ) : null}

                    <Select
                        value={filters.classroom_id || ALL}
                        onValueChange={(value) =>
                            visitFilters({
                                classroom_id: value === ALL ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-[200px]"
                            aria-label="Filter rombel"
                        >
                            <SelectValue placeholder="Semua rombel" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua rombel</SelectItem>
                            {classrooms.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatTile
                        icon={Users}
                        label="Siswa aktif"
                        value={formatNumber(summary.students)}
                    />
                    <StatTile
                        icon={ShieldAlert}
                        label="Pelanggaran"
                        value={`${formatNumber(summary.violation_count)} (${formatNumber(summary.violation_points)} pt)`}
                        hint={`Ringan ${summary.ringan_count} · Sedang ${summary.sedang_count} · Berat ${summary.berat_count}`}
                    />
                    <StatTile
                        icon={Award}
                        label="Kebaikan & prestasi"
                        value={`${formatNumber(summary.merit_count)} (${formatNumber(summary.merit_points)} pt)`}
                    />
                    <StatTile
                        icon={AlertTriangle}
                        label="Perlu perhatian"
                        value={formatNumber(attention.length)}
                        hint="Siswa dengan poin pelanggaran tertinggi"
                    />
                </div>

                {attention.length > 0 ? (
                    <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-foreground">
                            Siswa perlu perhatian ({monthLabel})
                        </h2>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {attention.map((item) => {
                                const d = formatDiff(item.violation_diff);

                                return (
                                    <div
                                        key={item.student_id}
                                        className="flex items-center justify-between gap-3 rounded-md border border-border/70 px-3 py-2 text-sm"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-medium text-foreground">
                                                {item.name}
                                            </p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {item.classroom_name} ·{' '}
                                                {item.violation_count}{' '}
                                                pelanggaran
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-2">
                                            <span className="font-semibold text-destructive tabular-nums">
                                                {item.violation_points} pt
                                            </span>
                                            <StatusBadge variant={d.variant}>
                                                {d.text}
                                            </StatusBadge>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>
                ) : null}

                {loadFailed ? (
                    <ErrorState
                        description="Periksa koneksi lalu coba muat ulang rekap bulanan adab."
                        onRetry={() => visitFilters({})}
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        data={rows.data}
                        rowKey={(row) => row.student_id}
                        loading={loading}
                        pagination={{
                            currentPage: rows.meta.current_page,
                            lastPage: rows.meta.last_page,
                            perPage: rows.meta.per_page,
                            total: rows.meta.total,
                            from: rows.meta.from,
                            to: rows.meta.to,
                        }}
                        onPageChange={(page) => visitFilters({}, page)}
                        empty={{
                            title: 'Belum ada data siswa',
                            description:
                                'Pilih unit, rombel, atau bulan lain untuk melihat rekap bulanan adab.',
                        }}
                    />
                )}
            </div>
        </>
    );
}

BehaviorMonthlyRecapPage.layout = (page: ReactNode) => (
    <StaffLayout
        breadcrumbs={[
            { title: 'Laporan', href: '#' },
            {
                title: 'Rekap Bulanan Adab',
                href: BehaviorMonthlyRecapController.index.url(),
            },
        ]}
    >
        {page}
    </StaffLayout>
);
