import { Head, router } from '@inertiajs/react';
import { BedDouble, Building2, UserCheck, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import OperationalReportController from '@/actions/App/Http/Controllers/Admin/OperationalReportController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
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

type RoomRow = {
    id: number;
    unit: string;
    building: string;
    name: string;
    gender_label: string;
    capacity: number;
    occupied: number;
    available: number;
    is_active: boolean;
};

type Props = {
    rooms: RoomRow[];
    summary: {
        room_count: number;
        capacity: number;
        occupied: number;
        available: number;
    };
    units: { id: number; code: string; name: string }[];
    filters: { unit_id: number | null; gender: string };
};

const ALL_VALUE = 'semua';

export default function DormitoryReport({
    rooms,
    summary,
    units,
    filters,
}: Props) {
    const applyFilters = (next: {
        unit_id?: number | null;
        gender?: string;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextGender =
            next.gender !== undefined ? next.gender : filters.gender;

        router.get(
            OperationalReportController.dormitory.url(),
            {
                unit_id: nextUnit ?? undefined,
                gender: nextGender || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<RoomRow>[] = [
        {
            key: 'room',
            label: 'Kamar & Gedung',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {row.unit} · {row.building}
                    </div>
                </div>
            ),
        },
        {
            key: 'gender',
            label: 'Putra / Putri',
            align: 'center',
            render: (row) => row.gender_label,
        },
        {
            key: 'capacity',
            label: 'Kapasitas',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => row.capacity,
        },
        {
            key: 'occupied',
            label: 'Terisi',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => row.occupied,
        },
        {
            key: 'available',
            label: 'Sisa Kursi/Kasur',
            align: 'center',
            render: (row) =>
                row.available > 0 ? (
                    <StatusBadge variant="success">
                        {row.available} kosong
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="warning">Penuh</StatusBadge>
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Hunian Asrama',
                    href: OperationalReportController.dormitory.url(),
                },
            ]}
        >
            <Head title="Hunian Asrama" />

            <div className="space-y-6">
                <PageHeader
                    title="Hunian Asrama"
                    description="Rekap kapasitas, keterisian, dan sisa tempat kamar asrama santri."
                    actions={<ExportButtons current />}
                />

                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <StatTile
                        label="Jumlah Kamar"
                        value={summary.room_count}
                        icon={Building2}
                        accent="blue"
                    />
                    <StatTile
                        label="Total Kapasitas"
                        value={summary.capacity}
                        icon={Users}
                        accent="violet"
                    />
                    <StatTile
                        label="Terisi"
                        value={summary.occupied}
                        icon={UserCheck}
                        accent="teal"
                    />
                    <StatTile
                        label="Kosong"
                        value={summary.available}
                        icon={BedDouble}
                        accent="amber"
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
                        value={filters.gender || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                gender: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua asrama" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Putra & Putri
                            </SelectItem>
                            <SelectItem value="L">Asrama Putra</SelectItem>
                            <SelectItem value="P">Asrama Putri</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={rooms}
                    rowKey={(row) => row.id}
                    empty={{
                        title: 'Belum ada kamar asrama',
                        description:
                            'Tambahkan kamar asrama di menu Kesiswaan & Asrama > Kamar Asrama.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

DormitoryReport.layout = (page: ReactNode) => page;
