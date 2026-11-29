import { Head, router } from '@inertiajs/react';
import { CalendarCheck, Clock, UserCheck, UserX } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import OperationalReportController from '@/actions/App/Http/Controllers/Admin/OperationalReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type StaffRow = {
    id: number;
    name: string;
    username: string;
    present: number;
    late: number;
    leave: number;
    sick: number;
    absent: number;
    total: number;
};

type Props = {
    rows: StaffRow[];
    totals: {
        present: number;
        late: number;
        leave: number;
        sick: number;
        absent: number;
    };
    filters: {
        date_from: string;
        date_to: string;
        search: string;
    };
};

export default function StaffAttendanceReport({
    rows,
    totals,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);

    const applyFilters = (next: {
        date_from?: string;
        date_to?: string;
        search?: string;
    }): void => {
        router.get(
            OperationalReportController.staffAttendance.url(),
            {
                date_from: next.date_from ?? filters.date_from,
                date_to: next.date_to ?? filters.date_to,
                search: (next.search ?? search).trim() || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<StaffRow>[] = [
        {
            key: 'name',
            label: 'Pegawai',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        @{row.username}
                    </div>
                </div>
            ),
        },
        {
            key: 'present',
            label: 'Hadir',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => row.present,
        },
        {
            key: 'late',
            label: 'Terlambat',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => row.late,
        },
        {
            key: 'leave',
            label: 'Izin',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => row.leave,
        },
        {
            key: 'sick',
            label: 'Sakit',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => row.sick,
        },
        {
            key: 'absent',
            label: 'Alpa',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => row.absent,
        },
        {
            key: 'total',
            label: 'Total',
            align: 'center',
            className: 'font-semibold tabular-nums',
            render: (row) => row.total,
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Rekap Absensi Pegawai',
                    href: OperationalReportController.staffAttendance.url(),
                },
            ]}
        >
            <Head title="Rekap Absensi Pegawai" />

            <div className="space-y-6">
                <PageHeader
                    title="Rekap Absensi Pegawai"
                    description="Ringkasan kehadiran guru dan staf dalam rentang tanggal tertentu."
                    actions={<ExportButtons current />}
                />

                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <StatTile
                        label="Hadir Tepat Waktu"
                        value={totals.present}
                        icon={UserCheck}
                        accent="teal"
                    />
                    <StatTile
                        label="Terlambat"
                        value={totals.late}
                        icon={Clock}
                        accent="amber"
                    />
                    <StatTile
                        label="Izin / Sakit"
                        value={totals.leave + totals.sick}
                        icon={CalendarCheck}
                        accent="blue"
                    />
                    <StatTile
                        label="Alpa"
                        value={totals.absent}
                        icon={UserX}
                        accent="orange"
                    />
                </div>

                <div className="flex flex-wrap items-center gap-3">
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

                    <form
                        className="flex flex-1 items-center gap-2 sm:max-w-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama pegawai..."
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(row) => row.id}
                    empty={{
                        title: 'Belum ada data pegawai',
                        description:
                            'Rekap kehadiran akan tampil sesuai periode yang dipilih.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

StaffAttendanceReport.layout = (page: ReactNode) => page;
