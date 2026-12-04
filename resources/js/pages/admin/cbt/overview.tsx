import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    ClipboardCheck,
    Download,
    FileSpreadsheet,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import CbtEssayScoreController from '@/actions/App/Http/Controllers/Admin/CbtEssayScoreController';
import CbtExamController from '@/actions/App/Http/Controllers/Admin/CbtExamController';
import CbtMonitorController from '@/actions/App/Http/Controllers/Admin/CbtMonitorController';
import CbtOverviewController from '@/actions/App/Http/Controllers/Admin/CbtOverviewController';
import CbtQuestionController from '@/actions/App/Http/Controllers/Admin/CbtQuestionController';
import CbtResultController from '@/actions/App/Http/Controllers/Admin/CbtResultController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type Mode = 'questions' | 'monitor' | 'results';

type ExamRow = {
    id: number;
    title: string;
    subject: string;
    subject_code: string;
    status: string;
    status_label: string;
    opens_at: string;
    closes_at: string;
    duration_minutes: number;
    questions_count: number;
    active_sessions_count: number;
    locked_sessions_count: number;
    submitted_sessions_count: number;
    final_results_count: number;
    awaiting_essay_count: number;
    can_edit: boolean;
    can_delete: boolean;
};

type Props = {
    mode: Mode;
    exams: PaginatedResource<ExamRow>;
    subjects: { id: number; label: string }[];
    statuses: { value: string; label: string }[];
    filters: {
        unit_id: number | null;
        subject_id: number | null;
        status: string;
        search: string;
    };
};

const ALL_VALUE = 'semua';

const metaByMode: Record<
    Mode,
    { title: string; description: string; routeUrl: () => string }
> = {
    questions: {
        title: 'Bank Soal',
        description:
            'Pilih ujian atau mata pelajaran untuk mengelola butir soal, impor Excel, dan koreksi kunci.',
        routeUrl: () => CbtOverviewController.questionBank.url(),
    },
    monitor: {
        title: 'Pantau Ujian',
        description:
            'Pilih ujian untuk memantau peserta aktif, sesi terkunci, tambah waktu, atau paksa selesai.',
        routeUrl: () => CbtOverviewController.monitor.url(),
    },
    results: {
        title: 'Hasil Ujian',
        description:
            'Rekap hasil ujian lintas ujian, input nilai essay, dan ekspor Excel.',
        routeUrl: () => CbtOverviewController.results.url(),
    },
};

const statusVariant: Record<string, StatusBadgeVariant> = {
    draft: 'muted',
    scheduled: 'default',
    running: 'success',
    finished: 'muted',
};

export default function CbtOverviewPage({
    mode,
    exams,
    subjects,
    statuses,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const meta = metaByMode[mode];

    const applyFilters = (next: {
        subject_id?: number | null;
        status?: string;
        search?: string;
        page?: number;
    }): void => {
        const baseUrl =
            mode === 'questions'
                ? CbtOverviewController.questionBank.url
                : mode === 'monitor'
                  ? CbtOverviewController.monitor.url
                  : CbtOverviewController.results.url;

        const nextSubject =
            next.subject_id !== undefined
                ? next.subject_id
                : filters.subject_id;
        const nextStatus = next.status ?? filters.status;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            baseUrl({
                query: {
                    unit_id: filters.unit_id ?? undefined,
                    subject_id: nextSubject ?? undefined,
                    status: nextStatus !== '' ? nextStatus : undefined,
                    search: nextSearch !== '' ? nextSearch : undefined,
                    page: next.page,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<ExamRow>[] = [
        {
            key: 'title',
            label: 'Ujian',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.title}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.subject} ({row.subject_code}) ·{' '}
                        {row.duration_minutes} menit
                    </div>
                </div>
            ),
        },
        {
            key: 'window',
            label: 'Jadwal',
            className: 'hidden @3xl:table-cell',
            render: (row) => (
                <div className="text-xs text-muted-foreground tabular-nums">
                    <DateText value={row.opens_at} /> –{' '}
                    <DateText value={row.closes_at} />
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (row) => (
                <StatusBadge variant={statusVariant[row.status] ?? 'muted'}>
                    {row.status_label}
                </StatusBadge>
            ),
        },
        {
            key: 'summary',
            label:
                mode === 'questions'
                    ? 'Jumlah Soal'
                    : mode === 'monitor'
                      ? 'Sesi Peserta'
                      : 'Rekap Nilai',
            render: (row) => {
                if (mode === 'questions') {
                    return (
                        <span className="font-medium tabular-nums">
                            {row.questions_count} soal
                        </span>
                    );
                }

                if (mode === 'monitor') {
                    return (
                        <div className="flex flex-wrap items-center gap-2 text-xs tabular-nums">
                            <StatusBadge variant="success">
                                {row.active_sessions_count} aktif
                            </StatusBadge>
                            {row.locked_sessions_count > 0 && (
                                <StatusBadge variant="warning">
                                    {row.locked_sessions_count} terkunci
                                </StatusBadge>
                            )}
                            <span className="text-muted-foreground">
                                {row.submitted_sessions_count} selesai
                            </span>
                        </div>
                    );
                }

                return (
                    <div className="flex flex-wrap items-center gap-2 text-xs tabular-nums">
                        <span className="font-medium">
                            {row.final_results_count} final
                        </span>
                        {row.awaiting_essay_count > 0 && (
                            <StatusBadge variant="warning">
                                {row.awaiting_essay_count} tunggu essay
                            </StatusBadge>
                        )}
                    </div>
                );
            },
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => {
                if (mode === 'questions') {
                    return (
                        <RowActions
                            itemName={row.title}
                            deleteTitle="Hapus paket soal ujian?"
                            deleteDescription={`Paket soal "${row.title}" beserta seluruh ${row.questions_count} butir soal di dalamnya akan dihapus permanen.`}
                            onEdit={
                                row.can_edit
                                    ? () =>
                                          router.visit(
                                              CbtQuestionController.index.url(
                                                  row.id,
                                              ),
                                          )
                                    : undefined
                            }
                            onDelete={
                                row.can_delete
                                    ? () =>
                                          router.delete(
                                              CbtExamController.destroy.url(
                                                  row.id,
                                              ),
                                              { preserveScroll: true },
                                          )
                                    : undefined
                            }
                        />
                    );
                }

                if (mode === 'monitor') {
                    return (
                        <Button asChild size="sm" variant="outline">
                            <Link href={CbtMonitorController.index.url(row.id)}>
                                <Activity className="size-4" />
                                Buka monitor
                            </Link>
                        </Button>
                    );
                }

                return (
                    <div className="flex flex-wrap justify-end gap-2">
                        {row.awaiting_essay_count > 0 && (
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={CbtEssayScoreController.index.url(
                                        row.id,
                                    )}
                                >
                                    <ClipboardCheck className="size-4" />
                                    Nilai essay
                                </Link>
                            </Button>
                        )}
                        <Button asChild size="sm" variant="outline">
                            <Link href={CbtResultController.index.url(row.id)}>
                                <FileSpreadsheet className="size-4" />
                                Lihat hasil
                            </Link>
                        </Button>
                        <Button asChild size="sm" variant="ghost">
                            <a href={CbtResultController.export.url(row.id)}>
                                <Download className="size-4" />
                                Excel
                            </a>
                        </Button>
                        <Button asChild size="sm" variant="ghost">
                            <a href={CbtResultController.exportPdf.url(row.id)}>
                                <Download className="size-4" />
                                PDF
                            </a>
                        </Button>
                    </div>
                );
            },
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                { title: meta.title, href: meta.routeUrl() },
            ]}
        >
            <Head title={meta.title} />

            <div className="space-y-6">
                <PageHeader
                    title={meta.title}
                    description={meta.description}
                    actions={
                        <Button asChild variant="outline">
                            <Link href={CbtExamController.index.url()}>
                                Jadwal Ujian
                            </Link>
                        </Button>
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <form
                        className="flex flex-1 flex-wrap items-center gap-2 sm:max-w-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search });
                        }}
                    >
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari judul ujian"
                            aria-label="Cari judul ujian"
                        />
                    </form>

                    <Select
                        value={
                            filters.subject_id
                                ? String(filters.subject_id)
                                : ALL_VALUE
                        }
                        onValueChange={(v) =>
                            applyFilters({
                                subject_id: v === ALL_VALUE ? null : Number(v),
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-52"
                            aria-label="Saring mata pelajaran"
                        >
                            <SelectValue placeholder="Mata pelajaran" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua mata pelajaran
                            </SelectItem>
                            {subjects.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={
                            filters.status !== '' ? filters.status : ALL_VALUE
                        }
                        onValueChange={(v) =>
                            applyFilters({ status: v === ALL_VALUE ? '' : v })
                        }
                    >
                        <SelectTrigger
                            className="w-40"
                            aria-label="Saring status ujian"
                        >
                            <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            {statuses.map((s) => (
                                <SelectItem key={s.value} value={s.value}>
                                    {s.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={exams.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: exams.meta.current_page,
                        lastPage: exams.meta.last_page,
                        perPage: exams.meta.per_page,
                        total: exams.meta.total,
                        from: exams.meta.from,
                        to: exams.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada ujian',
                        description:
                            'Buat jadwal ujian terlebih dahulu di menu Jadwal Ujian.',
                        action: (
                            <Button asChild>
                                <Link href={CbtExamController.index.url()}>
                                    Buka Jadwal Ujian
                                </Link>
                            </Button>
                        ),
                    }}
                />
            </div>
        </StaffLayout>
    );
}

CbtOverviewPage.layout = (page: ReactNode) => page;
