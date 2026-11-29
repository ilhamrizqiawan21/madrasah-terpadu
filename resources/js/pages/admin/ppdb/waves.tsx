import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import { StatusBadge } from '@/components/app/status-badge';
import { formatRupiah } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type Wave = {
    id: number;
    unit_id: number;
    unit: string;
    academic_year_id: number;
    academic_year: string;
    name: string;
    quota: number;
    form_fee: number;
    requirements: string | null;
    is_active: boolean;
    applicants_count: number;
    passed_count: number;
};

type Props = {
    waves: PaginatedResource<Wave>;
    filters: { search: string; unit: number | null };
    unitOptions: MasterOption[];
    yearOptions: MasterOption[];
};

const WAVE_NAMES: MasterOption[] = [
    {
        value: 'Gelombang 1 - Inden / Dini',
        label: 'Gelombang 1 - Inden / Dini',
    },
    { value: 'Gelombang 2 - Reguler', label: 'Gelombang 2 - Reguler' },
    {
        value: 'Gelombang 3 - Prestasi & Beasiswa',
        label: 'Gelombang 3 - Prestasi & Beasiswa',
    },
];

export default function PpdbWaves({
    waves,
    filters,
    unitOptions,
    yearOptions,
}: Props) {
    return (
        <MasterCrudPage<Wave>
            title="Pengaturan PPDB"
            description="Gelombang pendaftaran per unit dan tahun ajaran: kuota penerimaan, biaya formulir, dan syarat berkas."
            group="Penerimaan Siswa"
            itemNoun="gelombang"
            rows={waves}
            filters={filters}
            filterSelects={[
                {
                    key: 'unit',
                    label: 'Saring unit',
                    allLabel: 'Semua unit',
                    options: unitOptions,
                },
            ]}
            searchPlaceholder="Cari nama gelombang"
            urls={{
                index: PpdbController.waves.url(),
                store: PpdbController.storeWave.url(),
                update: (id) => PpdbController.updateWave.url(id),
                destroy: (id) => PpdbController.destroyWave.url(id),
            }}
            columns={[
                {
                    key: 'name',
                    label: 'Gelombang',
                    render: (w) => (
                        <div>
                            <div className="font-medium">{w.name}</div>
                            <div className="text-xs text-muted-foreground">
                                {w.unit} · {w.academic_year}
                            </div>
                        </div>
                    ),
                },
                {
                    key: 'quota',
                    label: 'Kuota (lulus / kuota)',
                    align: 'right',
                    render: (w) => (
                        <span className="tabular-nums">
                            {w.passed_count} / {w.quota}
                        </span>
                    ),
                },
                {
                    key: 'applicants_count',
                    label: 'Pendaftar',
                    align: 'right',
                    render: (w) => (
                        <span className="tabular-nums">
                            {w.applicants_count}
                        </span>
                    ),
                },
                {
                    key: 'form_fee',
                    label: 'Biaya formulir',
                    align: 'right',
                    render: (w) =>
                        w.form_fee > 0 ? formatRupiah(w.form_fee) : 'Gratis',
                },
                {
                    key: 'requirements',
                    label: 'Syarat berkas',
                    className: 'hidden @3xl:table-cell max-w-64',
                    render: (w) => (
                        <span className="text-xs text-muted-foreground">
                            {w.requirements ?? '—'}
                        </span>
                    ),
                },
                {
                    key: 'is_active',
                    label: 'Status',
                    render: (w) =>
                        w.is_active ? (
                            <StatusBadge variant="success">Dibuka</StatusBadge>
                        ) : (
                            <StatusBadge variant="muted">Ditutup</StatusBadge>
                        ),
                },
            ]}
            fields={[
                {
                    key: 'unit_id',
                    label: 'Unit sekolah',
                    type: 'select',
                    options: unitOptions,
                    required: true,
                },
                {
                    key: 'academic_year_id',
                    label: 'Tahun ajaran PPDB',
                    type: 'select',
                    options: yearOptions,
                    required: true,
                },
                {
                    key: 'name',
                    label: 'Gelombang pendaftaran',
                    type: 'select',
                    options: WAVE_NAMES,
                    required: true,
                    wide: true,
                },
                {
                    key: 'quota',
                    label: 'Kuota maksimal penerimaan (siswa)',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'form_fee',
                    label: 'Biaya pendaftaran formulir (Rp)',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'requirements',
                    label: 'Syarat berkas fisik',
                    type: 'textarea',
                    placeholder: 'Kartu Keluarga, Akta Lahir, Ijazah/SKL',
                    wide: true,
                },
                {
                    key: 'is_active',
                    label: 'Status pendaftaran',
                    type: 'select',
                    options: [
                        { value: '1', label: 'Dibuka' },
                        { value: '0', label: 'Ditutup' },
                    ],
                    required: true,
                },
            ]}
            defaults={{
                unit_id: filters.unit
                    ? String(filters.unit)
                    : (unitOptions[0]?.value ?? ''),
                academic_year_id: yearOptions[0]?.value ?? '',
                name: WAVE_NAMES[1].value,
                quota: '100',
                form_fee: '250000',
                requirements: 'Kartu Keluarga, Akta Lahir, Ijazah/SKL',
                is_active: '1',
            }}
            toForm={(w) => ({
                unit_id: String(w.unit_id),
                academic_year_id: String(w.academic_year_id),
                name: w.name,
                quota: String(w.quota),
                form_fee: String(w.form_fee),
                requirements: w.requirements ?? '',
                is_active: w.is_active ? '1' : '0',
            })}
            emptyDescription="Buat gelombang pendaftaran agar calon siswa bisa didaftarkan."
        />
    );
}

PpdbWaves.layout = masterLayout;
