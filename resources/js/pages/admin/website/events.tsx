import WebsiteEventController from '@/actions/App/Http/Controllers/Admin/Website/WebsiteEventController';
import { DateText } from '@/components/app/date-text';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import { StatusBadge } from '@/components/app/status-badge';
import type { PaginatedResource } from '@/types';

type Row = {
    id: number;
    unit_id: number | null;
    unit_name: string;
    title: string;
    category: string;
    category_label: string;
    starts_on: string;
    ends_on: string | null;
    time_text: string | null;
    location: string | null;
    description: string | null;
    is_published: boolean;
    timing: 'past' | 'today' | 'upcoming';
};

type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string; unit: number | null; category: string | null };
    unitOptions: MasterOption[];
    categoryOptions: MasterOption[];
};

export default function WebsiteEvents({
    rows,
    filters,
    unitOptions,
    categoryOptions,
}: Props) {
    return (
        <MasterCrudPage<Row>
            title="Agenda"
            description="Kalender kegiatan, ujian, libur, hari besar Islam, dan pertemuan wali. Agenda yang tampil muncul di beranda dan halaman Agenda situs."
            group="Website Sekolah"
            itemNoun="agenda"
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
                    key: 'category',
                    label: 'Saring kategori',
                    allLabel: 'Semua kategori',
                    options: categoryOptions,
                },
            ]}
            searchPlaceholder="Cari nama kegiatan"
            urls={{
                index: WebsiteEventController.index.url(),
                store: WebsiteEventController.store.url(),
                update: (id) => WebsiteEventController.update.url(id),
                destroy: (id) => WebsiteEventController.destroy.url(id),
            }}
            columns={[
                {
                    key: 'date',
                    label: 'Tanggal',
                    render: (r) => (
                        <span className="whitespace-nowrap tabular-nums">
                            <DateText value={r.starts_on} />
                            {r.ends_on && r.ends_on !== r.starts_on && (
                                <span className="block text-xs text-muted-foreground">
                                    s.d. <DateText value={r.ends_on} />
                                </span>
                            )}
                        </span>
                    ),
                },
                {
                    key: 'title',
                    label: 'Kegiatan',
                    render: (r) => (
                        <div>
                            <div className="font-medium">{r.title}</div>
                            <div className="text-xs text-muted-foreground">
                                {[r.time_text, r.location]
                                    .filter(Boolean)
                                    .join(', ') || r.unit_name}
                            </div>
                        </div>
                    ),
                },
                {
                    key: 'category',
                    label: 'Kategori',
                    className: 'hidden @3xl:table-cell',
                    render: (r) => r.category_label,
                },
                {
                    key: 'status',
                    label: 'Status',
                    render: (r) =>
                        !r.is_published ? (
                            <StatusBadge variant="muted">
                                Disembunyikan
                            </StatusBadge>
                        ) : r.timing === 'past' ? (
                            <StatusBadge variant="muted">
                                Sudah lewat
                            </StatusBadge>
                        ) : r.timing === 'today' ? (
                            <StatusBadge variant="attention">
                                Berlangsung
                            </StatusBadge>
                        ) : (
                            <StatusBadge variant="success">
                                Akan datang
                            </StatusBadge>
                        ),
                },
            ]}
            fields={[
                {
                    key: 'title',
                    label: 'Nama kegiatan',
                    required: true,
                    wide: true,
                },
                {
                    key: 'category',
                    label: 'Kategori',
                    type: 'select',
                    options: categoryOptions,
                },
                {
                    key: 'unit_id',
                    label: 'Unit',
                    type: 'select',
                    options: [
                        { value: '0', label: 'Semua unit' },
                        ...unitOptions,
                    ],
                },
                {
                    key: 'starts_on',
                    label: 'Tanggal mulai',
                    type: 'date',
                    required: true,
                },
                {
                    key: 'ends_on',
                    label: 'Tanggal selesai (bila lebih dari sehari)',
                    type: 'date',
                },
                {
                    key: 'time_text',
                    label: 'Waktu',
                    placeholder: 'Mis. 08.00–11.00 WITA',
                },
                { key: 'location', label: 'Tempat' },
                {
                    key: 'description',
                    label: 'Keterangan',
                    type: 'textarea',
                    wide: true,
                },
                {
                    key: 'is_published',
                    label: 'Status',
                    type: 'select',
                    options: [
                        { value: '1', label: 'Tampil di situs' },
                        { value: '0', label: 'Disembunyikan' },
                    ],
                },
            ]}
            defaults={{
                title: '',
                category: 'academic',
                unit_id: '0',
                starts_on: '',
                ends_on: '',
                time_text: '',
                location: '',
                description: '',
                is_published: '1',
            }}
            toForm={(r) => ({
                title: r.title,
                category: r.category,
                unit_id: r.unit_id ? String(r.unit_id) : '0',
                starts_on: r.starts_on,
                ends_on: r.ends_on ?? '',
                time_text: r.time_text ?? '',
                location: r.location ?? '',
                description: r.description ?? '',
                is_published: r.is_published ? '1' : '0',
            })}
            emptyDescription="Belum ada agenda. Tambahkan jadwal ujian, libur, atau kegiatan agar tampil di situs."
        />
    );
}

WebsiteEvents.layout = masterLayout;
