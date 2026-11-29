import LedgerAccountController from '@/actions/App/Http/Controllers/Admin/Accounting/LedgerAccountController';
import { ExportButtons } from '@/components/app/export-buttons';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import { StatusBadge } from '@/components/app/status-badge';
import type { PaginatedResource } from '@/types';

type Row = {
    id: number;
    unit_id: number;
    unit_name: string;
    code: string;
    name: string;
    type: string;
    is_active: boolean;
    is_system: boolean;
    mapped: boolean;
};

type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string; unit: number | null; type: string | null };
    unitOptions: MasterOption[];
    typeOptions: MasterOption[];
};

export default function LedgerAccounts({
    rows,
    filters,
    unitOptions,
    typeOptions,
}: Props) {
    const label = (value: string) =>
        typeOptions.find((o) => o.value === value)?.label ?? value;

    return (
        <MasterCrudPage<Row>
            title="Akun Rekening"
            description="Bagan akun pembukuan berpasangan per unit. Akun bawaan (Kas, Bank, Titipan, Ekuitas, dsb.) dibuat otomatis; tambahkan akun pendapatan dan beban sesuai kebutuhan lalu petakan di Pemetaan Akun Biaya."
            group="Akuntansi & Kas"
            itemNoun="akun"
            rows={rows}
            filters={filters}
            filterSelects={[
                {
                    key: 'unit',
                    label: 'Saring unit',
                    allLabel: 'Semua unit',
                    options: unitOptions,
                },
                {
                    key: 'type',
                    label: 'Saring jenis akun',
                    allLabel: 'Semua jenis',
                    options: typeOptions,
                },
            ]}
            searchPlaceholder="Cari kode atau nama akun"
            headerActions={<ExportButtons current />}
            urls={{
                index: LedgerAccountController.index.url(),
                store: LedgerAccountController.store.url(),
                update: (id) => LedgerAccountController.update.url(id),
                destroy: (id) => LedgerAccountController.destroy.url(id),
            }}
            columns={[
                {
                    key: 'code',
                    label: 'Kode',
                    className: 'tabular-nums whitespace-nowrap',
                    render: (r) => r.code,
                },
                {
                    key: 'name',
                    label: 'Nama akun',
                    render: (r) => (
                        <span className="font-medium">
                            {r.name}
                            {r.is_system && (
                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                    (bawaan)
                                </span>
                            )}
                        </span>
                    ),
                },
                {
                    key: 'type',
                    label: 'Jenis',
                    render: (r) => label(r.type),
                },
                {
                    key: 'unit',
                    label: 'Unit',
                    className: 'hidden @3xl:table-cell',
                    render: (r) => r.unit_name,
                },
                {
                    key: 'status',
                    label: 'Status',
                    className: 'hidden @3xl:table-cell',
                    render: (r) =>
                        r.is_active ? (
                            <StatusBadge variant="success">Aktif</StatusBadge>
                        ) : (
                            <StatusBadge variant="muted">Nonaktif</StatusBadge>
                        ),
                },
            ]}
            fields={[
                {
                    key: 'unit_id',
                    label: 'Unit',
                    type: 'select',
                    options: unitOptions,
                },
                {
                    key: 'type',
                    label: 'Jenis akun',
                    type: 'select',
                    options: typeOptions,
                },
                {
                    key: 'code',
                    label: 'Kode',
                    required: true,
                    placeholder: 'Mis. 4-110',
                },
                {
                    key: 'name',
                    label: 'Nama akun',
                    required: true,
                    placeholder: 'Mis. Pendapatan SPP MI',
                },
                {
                    key: 'is_active',
                    label: 'Status',
                    type: 'select',
                    options: [
                        { value: '1', label: 'Aktif' },
                        {
                            value: '0',
                            label: 'Nonaktif (tidak bisa dipilih lagi)',
                        },
                    ],
                    wide: true,
                },
            ]}
            defaults={{
                unit_id: unitOptions[0]?.value ?? '',
                type: 'income',
                code: '',
                name: '',
                is_active: '1',
            }}
            toForm={(r) => ({
                unit_id: String(r.unit_id),
                type: r.type,
                code: r.code,
                name: r.name,
                is_active: r.is_active ? '1' : '0',
            })}
            emptyDescription="Akun bawaan dibuat otomatis saat halaman ini dibuka. Tambahkan akun pendapatan dan beban sesuai kebutuhan."
        />
    );
}

LedgerAccounts.layout = masterLayout;
