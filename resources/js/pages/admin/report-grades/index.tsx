import { Head, Link, router } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type Row = {
    id: number;
    subject: string;
    classroom: string;
    teacher: string;
    scopes_count: number;
    mid_submitted: boolean;
    final_submitted: boolean;
    can_edit: boolean;
};

type Props = {
    assignments: PaginatedResource<Row>;
    filters: { search: string };
};

function SubmissionBadge({ submitted }: { submitted: boolean }) {
    return submitted ? (
        <StatusBadge variant="success">Terkirim</StatusBadge>
    ) : (
        <StatusBadge variant="muted">Belum dikirim</StatusBadge>
    );
}

export default function ReportGradesIndex({ assignments, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const visit = (query: Record<string, string | number>): void =>
        router.get(
            ReportGradeController.index.url(),
            Object.fromEntries(
                Object.entries(query).filter(([, v]) => String(v) !== ''),
            ),
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'subject',
            label: 'Mata pelajaran',
            render: (r) => <span className="font-medium">{r.subject}</span>,
        },
        { key: 'classroom', label: 'Rombel', render: (r) => r.classroom },
        {
            key: 'teacher',
            label: 'Guru',
            className: 'hidden @3xl:table-cell',
            render: (r) => r.teacher,
        },
        {
            key: 'scopes',
            label: 'Lingkup materi',
            align: 'right',
            className: 'hidden @2xl:table-cell',
            render: (r) => r.scopes_count,
        },
        {
            key: 'mid',
            label: 'STS',
            render: (r) => <SubmissionBadge submitted={r.mid_submitted} />,
        },
        {
            key: 'final',
            label: 'Akhir semester',
            className: 'hidden @xl:table-cell',
            render: (r) => <SubmissionBadge submitted={r.final_submitted} />,
        },
        {
            key: 'actions',
            label: 'Aksi',
            render: (r) => (
                <Button asChild size="sm" variant="soft">
                    <Link href={ReportGradeController.show.url(r.id)}>
                        <ClipboardList className="size-4" strokeWidth={1.75} />
                        {r.can_edit ? 'Isi nilai' : 'Lihat nilai'}
                    </Link>
                </Button>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Penilaian Rapor',
                    href: ReportGradeController.index.url(),
                },
            ]}
        >
            <Head title="Penilaian Rapor" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Penilaian Rapor"
                    description="Nilai sumatif lingkup materi, STS, dan sumatif akhir per mapel. Format nilai mengikuti template RDM."
                />

                <Input
                    type="search"
                    value={search}
                    onChange={(e) => {
                        const value = e.target.value;
                        setSearch(value);
                        window.clearTimeout(timer.current);
                        timer.current = window.setTimeout(
                            () => visit({ search: value }),
                            300,
                        );
                    }}
                    placeholder="Cari mapel, rombel, atau guru"
                    aria-label="Cari mapel, rombel, atau guru"
                    className="w-full @3xl:w-80"
                />

                <DataTable
                    columns={columns}
                    data={assignments.data}
                    rowKey={(r) => r.id}
                    loading={loading}
                    pagination={{
                        currentPage: assignments.meta.current_page,
                        lastPage: assignments.meta.last_page,
                        perPage: assignments.meta.per_page,
                        total: assignments.meta.total,
                        from: assignments.meta.from,
                        to: assignments.meta.to,
                    }}
                    onPageChange={(page) => visit({ search, page })}
                    empty={{
                        title: 'Belum ada penugasan mengajar',
                        description:
                            'Penugasan guru per mapel dan rombel diatur admin di menu Mapel & Penugasan Guru.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

ReportGradesIndex.layout = (page: ReactNode) => page;
