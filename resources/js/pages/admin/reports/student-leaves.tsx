import { Head, router } from '@inertiajs/react';
import { CheckCircle2, FileText, HeartPulse, Thermometer } from 'lucide-react';
import type { ReactNode } from 'react';
import OperationalReportController from '@/actions/App/Http/Controllers/Admin/OperationalReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { ExportButtons } from '@/components/app/export-buttons';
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
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type LeaveRow = {
    id: number;
    unit: string;
    student_name: string;
    student_nis: string;
    type: string;
    type_label: string;
    starts_on: string;
    ends_on: string;
    reason: string;
    status: string;
    status_label: string;
};

type Props = {
    leaves: PaginatedResource<LeaveRow>;
    summary: {
        total: number;
        sick: number;
        leave: number;
        approved: number;
    };
    units: { id: number; code: string; name: string }[];
    filters: {
        unit_id: number | null;
        type: string;
        status: string;
        date_from: string;
        date_to: string;
    };
};

const ALL_VALUE = 'semua';

export default function StudentLeavesReport({
    leaves,
    summary,
    units,
    filters,
}: Props) {
    const applyFilters = (next: {
        unit_id?: number | null;
        type?: string;
        status?: string;
        date_from?: string;
        date_to?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextType = next.type !== undefined ? next.type : filters.type;
        const nextStatus =
            next.status !== undefined ? next.status : filters.status;

        router.get(
            OperationalReportController.studentLeaves.url(),
            {
                unit_id: nextUnit ?? undefined,
                type: nextType || undefined,
                status: nextStatus || undefined,
                date_from: next.date_from ?? filters.date_from,
                date_to: next.date_to ?? filters.date_to,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<LeaveRow>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.student_name}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {row.unit} · NIS {row.student_nis}
                    </div>
                </div>
            ),
        },
        {
            key: 'type',
            label: 'Jenis',
            align: 'center',
            render: (row) => (
                <StatusBadge
                    variant={row.type === 'sick' ? 'warning' : 'default'}
                >
                    {row.type_label}
                </StatusBadge>
            ),
        },
        {
            key: 'dates',
            label: 'Tanggal',
            render: (row) => (
                <span className="text-sm tabular-nums">
                    <DateText value={row.starts_on} /> –{' '}
                    <DateText value={row.ends_on} />
                </span>
            ),
        },
        {
            key: 'reason',
            label: 'Keterangan',
            render: (row) => (
                <span className="text-sm text-muted-foreground">
                    {row.reason}
                </span>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) =>
                row.status === 'approved' ? (
                    <StatusBadge variant="success">
                        {row.status_label}
                    </StatusBadge>
                ) : row.status === 'rejected' ? (
                    <StatusBadge variant="destructive">
                        {row.status_label}
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="muted">
                        {row.status_label}
                    </StatusBadge>
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Izin & Sakit Siswa',
                    href: OperationalReportController.studentLeaves.url(),
                },
            ]}
        >
            <Head title="Izin & Sakit Siswa" />

            <div className="space-y-6">
                <PageHeader
                    title="Izin & Sakit Siswa"
                    description="Rekap pengajuan surat izin dan keterangan sakit siswa per unit dan periode."
                    actions={<ExportButtons current />}
                />

                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <StatTile
                        label="Total Pengajuan"
                        value={summary.total}
                        icon={FileText}
                        accent="blue"
                    />
                    <StatTile
                        label="Sakit"
                        value={summary.sick}
                        icon={Thermometer}
                        accent="orange"
                    />
                    <StatTile
                        label="Izin"
                        value={summary.leave}
                        icon={HeartPulse}
                        accent="amber"
                    />
                    <StatTile
                        label="Disetujui"
                        value={summary.approved}
                        icon={CheckCircle2}
                        accent="teal"
                    />
                </div>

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
                        value={filters.type || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                type: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger className="w-36">
                            <SelectValue placeholder="Semua jenis" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua jenis
                            </SelectItem>
                            <SelectItem value="excused">Izin</SelectItem>
                            <SelectItem value="sick">Sakit</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                status: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            <SelectItem value="pending">Menunggu</SelectItem>
                            <SelectItem value="approved">Disetujui</SelectItem>
                            <SelectItem value="rejected">Ditolak</SelectItem>
                        </SelectContent>
                    </Select>

                    <div className="w-40">
                        <DateInput
                            value={filters.date_from}
                            onChange={(e) =>
                                applyFilters({ date_from: e.target.value })
                            }
                        />
                    </div>
                    <span className="text-sm text-muted-foreground">s.d.</span>
                    <div className="w-40">
                        <DateInput
                            value={filters.date_to}
                            onChange={(e) =>
                                applyFilters({ date_to: e.target.value })
                            }
                        />
                    </div>
                </div>

                <DataTable
                    columns={columns}
                    data={leaves.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: leaves.meta.current_page,
                        lastPage: leaves.meta.last_page,
                        perPage: leaves.meta.per_page,
                        total: leaves.meta.total,
                        from: leaves.meta.from,
                        to: leaves.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada pengajuan izin atau sakit',
                        description:
                            'Data izin dan sakit siswa pada periode ini akan tampil di sini.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

StudentLeavesReport.layout = (page: ReactNode) => page;
