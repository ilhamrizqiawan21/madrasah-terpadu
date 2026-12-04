import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import ReportRemedialReportController from '@/actions/App/Http/Controllers/Admin/ReportRemedialReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ExportButtons } from '@/components/app/export-buttons';
import { FilterSelect } from '@/components/app/filter-select';
import { PageHeader } from '@/components/app/page-header';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Row = {
    unit: string;
    classroom: string;
    subject: string;
    teacher: string;
    programs: number;
    participants: number;
    scored: number;
    passed: number;
    not_passed: number;
};

type Props = {
    summary: {
        programs: number;
        participants: number;
        scored: number;
        passed: number;
        not_passed: number;
    };
    rows: Row[];
    filters: {
        unit_id: number | null;
        term: string;
    };
    units: { value: string; label: string }[];
    canChooseUnit: boolean;
};

export default function RemedialRecap({
    summary,
    rows,
    filters,
    units,
    canChooseUnit,
}: Props) {
    const visit = (next: Partial<Props['filters']>) => {
        router.get(
            ReportRemedialReportController.recap.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(
                    ([, v]) => v !== null && v !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<Row>[] = [
        { key: 'unit', label: 'Unit', render: (r) => r.unit },
        { key: 'classroom', label: 'Rombel', render: (r) => r.classroom },
        {
            key: 'subject',
            label: 'Mapel & Guru',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.subject}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.teacher}
                    </div>
                </div>
            ),
        },
        {
            key: 'programs',
            label: 'Program',
            align: 'right',
            className: 'tabular-nums',
            render: (r) => r.programs,
        },
        {
            key: 'participants',
            label: 'Peserta',
            align: 'right',
            className: 'tabular-nums',
            render: (r) => r.participants,
        },
        {
            key: 'scored',
            label: 'Dinilai',
            align: 'right',
            className: 'tabular-nums',
            render: (r) => r.scored,
        },
        {
            key: 'passed',
            label: 'Tuntas',
            align: 'right',
            className:
                'tabular-nums font-medium text-emerald-700 dark:text-emerald-400',
            render: (r) => r.passed,
        },
        {
            key: 'not_passed',
            label: 'Belum tuntas',
            align: 'right',
            className: 'tabular-nums text-destructive',
            render: (r) => r.not_passed,
        },
    ];

    const stats = [
        { label: 'Program remedial', value: summary.programs },
        { label: 'Total peserta', value: summary.participants },
        { label: 'Sudah dinilai', value: summary.scored },
        { label: 'Tuntas (≥ KKTP)', value: summary.passed },
        { label: 'Belum tuntas', value: summary.not_passed },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Rekap Remedial',
                    href: ReportRemedialReportController.recap(),
                },
            ]}
        >
            <Head title="Rekap Remedial" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Rekap Remedial"
                    description="Ringkasan pelaksanaan dan ketuntasan remedial per mata pelajaran dan rombel."
                    actions={<ExportButtons current />}
                />

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    {stats.map((st) => (
                        <div
                            key={st.label}
                            className="rounded-lg border border-border bg-card p-3.5 shadow-xs"
                        >
                            <p className="text-xs text-muted-foreground">
                                {st.label}
                            </p>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">
                                {st.value}
                            </p>
                        </div>
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {canChooseUnit ? (
                        <FilterSelect
                            label="Unit"
                            all="Semua unit"
                            value={
                                filters.unit_id ? String(filters.unit_id) : ''
                            }
                            options={units}
                            onChange={(v) =>
                                visit({ unit_id: v ? Number(v) : null })
                            }
                        />
                    ) : null}
                    <FilterSelect
                        label="Jenis rapor"
                        all=""
                        value={filters.term}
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
                    rowKey={(r) => `${r.unit}-${r.classroom}-${r.subject}`}
                    empty={{
                        title: 'Belum ada data rekap remedial',
                        description:
                            'Rekap akan terisi otomatis setelah guru membuat program remedial.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

RemedialRecap.layout = (page: ReactNode) => page;
