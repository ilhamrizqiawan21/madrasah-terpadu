import type { ReactNode } from 'react';
import StaffAttendancePenaltyController from '@/actions/App/Http/Controllers/Admin/StaffAttendancePenaltyController';
import type { MasterOption } from '@/components/app/master-crud-page';
import { MasterCrudPage } from '@/components/app/master-crud-page';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import type { PaginatedResource } from '@/types';

type PenaltyRow = {
    id: number;
    unit_id: number;
    unit_name: string;
    name: string;
    kind: string;
    kind_label: string;
    min_minutes: number;
    amount: number;
    amount_formatted: string;
    is_active: string;
    status_label: string;
    notes: string;
};

type Props = {
    penalties: PaginatedResource<PenaltyRow>;
    filters: { search: string; unit: number | null; kind: string | null };
    unitOptions: MasterOption[];
    kindOptions: MasterOption[];
};

const statusOptions: MasterOption[] = [
    { value: '1', label: 'Aktif' },
    { value: '0', label: 'Nonaktif' },
];

export default function StaffAttendancePenaltiesPage({
    penalties,
    filters,
    unitOptions,
    kindOptions,
}: Props) {
    return (
        <MasterCrudPage<PenaltyRow>
            title="Denda & Potongan"
            description="Aturan potongan per unit. Saat Penggajian membuat draf, potongan dihitung otomatis dari presensi pegawai: terlambat dan pulang cepat per kejadian (ambang menit tertinggi yang terlampaui), alpa, izin, dan sakit per hari."
            group="Absensi"
            itemNoun="aturan potongan"
            rows={penalties}
            filters={filters}
            filterSelects={[
                {
                    key: 'unit',
                    label: 'Unit',
                    allLabel: 'Semua unit',
                    options: unitOptions,
                },
                {
                    key: 'kind',
                    label: 'Jenis',
                    allLabel: 'Semua jenis',
                    options: kindOptions,
                },
            ]}
            searchPlaceholder="Cari nama aturan"
            columns={[
                {
                    key: 'name',
                    label: 'Aturan',
                    render: (row) => (
                        <div>
                            <div className="font-medium text-foreground">
                                {row.name}
                            </div>
                            {row.notes && (
                                <div className="text-xs text-muted-foreground">
                                    {row.notes}
                                </div>
                            )}
                        </div>
                    ),
                },
                {
                    key: 'unit_name',
                    label: 'Unit',
                    className: 'hidden @3xl:table-cell',
                    render: (row) => (
                        <span className="text-sm text-muted-foreground">
                            {row.unit_name}
                        </span>
                    ),
                },
                {
                    key: 'kind_label',
                    label: 'Jenis',
                    render: (row) => (
                        <StatusBadge variant="muted">
                            {row.kind_label}
                        </StatusBadge>
                    ),
                },
                {
                    key: 'min_minutes',
                    label: 'Minimal Menit',
                    className: 'hidden @3xl:table-cell',
                    render: (row) => (
                        <span className="tabular-nums">
                            {row.kind === 'absent'
                                ? '—'
                                : `${row.min_minutes} menit`}
                        </span>
                    ),
                },
                {
                    key: 'amount',
                    label: 'Potongan',
                    align: 'right',
                    render: (row) => (
                        <span className="font-medium tabular-nums">
                            <MoneyText amount={row.amount} />
                        </span>
                    ),
                },
                {
                    key: 'status',
                    label: 'Status',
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
                    key: 'kind',
                    label: 'Jenis Pelanggaran',
                    type: 'select',
                    options: kindOptions,
                    required: true,
                },
                {
                    key: 'name',
                    label: 'Nama Aturan',
                    placeholder: 'Contoh: Terlambat > 15 menit',
                    required: true,
                    wide: true,
                },
                {
                    key: 'min_minutes',
                    label: 'Minimal Menit',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'amount',
                    label: 'Nominal Potongan (Rp)',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'is_active',
                    label: 'Status',
                    type: 'select',
                    options: statusOptions,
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
                index: StaffAttendancePenaltyController.index.url(),
                store: StaffAttendancePenaltyController.store.url(),
                update: (id) => StaffAttendancePenaltyController.update.url(id),
                destroy: (id) =>
                    StaffAttendancePenaltyController.destroy.url(id),
            }}
            toForm={(row) => ({
                unit_id: String(row.unit_id),
                kind: row.kind,
                name: row.name,
                min_minutes: String(row.min_minutes),
                amount: String(row.amount),
                is_active: row.is_active,
                notes: row.notes,
            })}
            defaults={{
                unit_id: unitOptions[0]?.value ?? '',
                kind: kindOptions[0]?.value ?? 'late',
                name: '',
                min_minutes: '15',
                amount: '0',
                is_active: '1',
                notes: '',
            }}
            emptyDescription="Tambahkan aturan potongan keterlambatan atau ketidakhadiran pegawai untuk unit Anda."
        />
    );
}

StaffAttendancePenaltiesPage.layout = (page: ReactNode) => page;
