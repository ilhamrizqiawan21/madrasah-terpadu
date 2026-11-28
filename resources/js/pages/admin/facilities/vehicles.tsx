import type { ReactNode } from 'react';
import TransportVehicleController from '@/actions/App/Http/Controllers/Admin/TransportVehicleController';
import type { MasterOption } from '@/components/app/master-crud-page';
import { MasterCrudPage } from '@/components/app/master-crud-page';
import { StatusBadge } from '@/components/app/status-badge';
import type { PaginatedResource } from '@/types';

type VehicleRow = {
    id: number;
    unit_id: number;
    unit_name: string;
    code: string;
    plate_number: string;
    name: string;
    driver_name: string;
    driver_phone: string;
    capacity: number;
    routes_count: number;
    is_active: string;
    status_label: string;
};

type Props = {
    vehicles: PaginatedResource<VehicleRow>;
    filters: { search: string; unit: number | null };
    unitOptions: MasterOption[];
};

const statusOptions: MasterOption[] = [
    { value: '1', label: 'Aktif' },
    { value: '0', label: 'Nonaktif' },
];

export default function TransportVehiclesIndex({
    vehicles,
    filters,
    unitOptions,
}: Props) {
    return (
        <MasterCrudPage<VehicleRow>
            title="Kendaraan Antar-Jemput"
            description="Daftar armada antar-jemput siswa, sopir, dan kapasitas penumpang."
            group="Fasilitas"
            itemNoun="kendaraan"
            rows={vehicles}
            filters={filters}
            filterSelects={[
                {
                    key: 'unit',
                    label: 'Unit',
                    allLabel: 'Semua unit',
                    options: unitOptions,
                },
            ]}
            searchPlaceholder="Cari kode / plat / sopir..."
            columns={[
                {
                    key: 'name',
                    label: 'Kendaraan',
                    render: (row) => (
                        <div>
                            <div className="font-medium text-foreground">
                                {row.name}
                            </div>
                            <div className="text-xs text-muted-foreground tabular-nums">
                                {row.code} · {row.plate_number} ·{' '}
                                {row.unit_name}
                            </div>
                        </div>
                    ),
                },
                {
                    key: 'driver',
                    label: 'Sopir',
                    render: (row) => (
                        <div className="text-sm">
                            <div>{row.driver_name}</div>
                            {row.driver_phone && (
                                <div className="text-xs text-muted-foreground tabular-nums">
                                    {row.driver_phone}
                                </div>
                            )}
                        </div>
                    ),
                },
                {
                    key: 'capacity',
                    label: 'Kapasitas',
                    align: 'center',
                    className: 'tabular-nums',
                    render: (row) => `${row.capacity} kursi`,
                },
                {
                    key: 'status',
                    label: 'Status',
                    align: 'center',
                    render: (row) => (
                        <StatusBadge
                            variant={
                                row.is_active === '1' ? 'success' : 'muted'
                            }
                        >
                            {row.status_label}
                        </StatusBadge>
                    ),
                },
            ]}
            fields={[
                {
                    key: 'unit_id',
                    label: 'Unit',
                    type: 'select',
                    options: unitOptions,
                    required: true,
                },
                {
                    key: 'code',
                    label: 'Kode kendaraan',
                    required: true,
                },
                {
                    key: 'plate_number',
                    label: 'Nomor polisi',
                    required: true,
                },
                {
                    key: 'capacity',
                    label: 'Kapasitas kursi',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'name',
                    label: 'Nama kendaraan',
                    required: true,
                    wide: true,
                },
                {
                    key: 'driver_name',
                    label: 'Nama sopir',
                    required: true,
                },
                {
                    key: 'driver_phone',
                    label: 'No. HP sopir (opsional)',
                },
                {
                    key: 'is_active',
                    label: 'Status',
                    type: 'select',
                    options: statusOptions,
                    required: true,
                },
            ]}
            urls={{
                index: TransportVehicleController.index.url(),
                store: TransportVehicleController.store.url(),
                update: (id) => TransportVehicleController.update.url(id),
                destroy: (id) => TransportVehicleController.destroy.url(id),
            }}
            toForm={(row) => ({
                unit_id: String(row.unit_id),
                code: row.code,
                plate_number: row.plate_number,
                name: row.name,
                driver_name: row.driver_name,
                driver_phone: row.driver_phone,
                capacity: String(row.capacity),
                is_active: row.is_active,
            })}
            defaults={{
                unit_id: unitOptions[0]?.value ?? '',
                code: '',
                plate_number: '',
                name: '',
                driver_name: '',
                driver_phone: '',
                capacity: '12',
                is_active: '1',
            }}
            emptyDescription="Tambahkan kendaraan antar-jemput siswa terlebih dahulu."
        />
    );
}

TransportVehiclesIndex.layout = (page: ReactNode) => page;
