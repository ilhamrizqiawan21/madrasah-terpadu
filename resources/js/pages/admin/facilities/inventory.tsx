import type { ReactNode } from 'react';
import InventoryAssetController from '@/actions/App/Http/Controllers/Admin/InventoryAssetController';
import type { MasterOption } from '@/components/app/master-crud-page';
import { ExportButtons } from '@/components/app/export-buttons';
import { MasterCrudPage } from '@/components/app/master-crud-page';
import { StatusBadge } from '@/components/app/status-badge';
import type { PaginatedResource } from '@/types';

type AssetRow = {
    id: number;
    unit_id: number;
    unit_name: string;
    code: string;
    name: string;
    category: string;
    location: string;
    quantity: number;
    condition: string;
    condition_label: string;
    acquired_on: string;
    notes: string;
};

type Props = {
    assets: PaginatedResource<AssetRow>;
    filters: { search: string; unit: number | null; condition: string | null };
    unitOptions: MasterOption[];
    conditionOptions: MasterOption[];
};

export default function InventoryIndex({
    assets,
    filters,
    unitOptions,
    conditionOptions,
}: Props) {
    return (
        <MasterCrudPage<AssetRow>
            title="Inventaris"
            headerActions={<ExportButtons current />}
            description="Daftar aset dan sarana sekolah per unit beserta kondisi dan lokasinya."
            group="Fasilitas"
            itemNoun="aset"
            rows={assets}
            filters={filters}
            filterSelects={[
                {
                    key: 'unit',
                    label: 'Unit',
                    allLabel: 'Semua unit',
                    options: unitOptions,
                },
                {
                    key: 'condition',
                    label: 'Kondisi',
                    allLabel: 'Semua kondisi',
                    options: conditionOptions,
                },
            ]}
            searchPlaceholder="Cari kode / nama / lokasi..."
            columns={[
                {
                    key: 'name',
                    label: 'Aset',
                    render: (row) => (
                        <div>
                            <div className="font-medium text-foreground">
                                {row.name}
                            </div>
                            <div className="text-xs text-muted-foreground tabular-nums">
                                {row.code} · {row.unit_name} · {row.category}
                            </div>
                        </div>
                    ),
                },
                {
                    key: 'location',
                    label: 'Lokasi',
                    render: (row) =>
                        row.location || (
                            <span className="text-muted-foreground">—</span>
                        ),
                },
                {
                    key: 'quantity',
                    label: 'Jumlah',
                    align: 'center',
                    className: 'tabular-nums',
                    render: (row) => row.quantity,
                },
                {
                    key: 'condition',
                    label: 'Kondisi',
                    align: 'center',
                    render: (row) =>
                        row.condition === 'good' ? (
                            <StatusBadge variant="success">
                                {row.condition_label}
                            </StatusBadge>
                        ) : row.condition === 'fair' ? (
                            <StatusBadge variant="warning">
                                {row.condition_label}
                            </StatusBadge>
                        ) : (
                            <StatusBadge variant="destructive">
                                {row.condition_label}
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
                    label: 'Kode aset',
                    required: true,
                },
                {
                    key: 'name',
                    label: 'Nama aset',
                    required: true,
                    wide: true,
                },
                {
                    key: 'category',
                    label: 'Kategori',
                    required: true,
                },
                {
                    key: 'location',
                    label: 'Lokasi (opsional)',
                },
                {
                    key: 'quantity',
                    label: 'Jumlah',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'condition',
                    label: 'Kondisi',
                    type: 'select',
                    options: conditionOptions,
                    required: true,
                },
                {
                    key: 'notes',
                    label: 'Catatan (opsional)',
                    type: 'textarea',
                    wide: true,
                },
            ]}
            urls={{
                index: InventoryAssetController.index.url(),
                store: InventoryAssetController.store.url(),
                update: (id) => InventoryAssetController.update.url(id),
                destroy: (id) => InventoryAssetController.destroy.url(id),
            }}
            toForm={(row) => ({
                unit_id: String(row.unit_id),
                code: row.code,
                name: row.name,
                category: row.category,
                location: row.location,
                quantity: String(row.quantity),
                condition: row.condition,
                notes: row.notes,
            })}
            defaults={{
                unit_id: unitOptions[0]?.value ?? '',
                code: '',
                name: '',
                category: '',
                location: '',
                quantity: '1',
                condition: 'good',
                notes: '',
            }}
            emptyDescription="Tambahkan daftar aset dan sarana sekolah per unit."
        />
    );
}

InventoryIndex.layout = (page: ReactNode) => page;
