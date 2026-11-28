import WebsiteMenuController from '@/actions/App/Http/Controllers/Admin/Website/WebsiteMenuController';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import { StatusBadge } from '@/components/app/status-badge';
import type { PaginatedResource } from '@/types';

type Row = {
    id: number;
    parent_id: number | null;
    parent_label: string | null;
    label: string;
    url: string;
    sort_order: number;
    open_new_tab: boolean;
    is_active: boolean;
};

type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string };
    parentOptions: MasterOption[];
    quickUrls: string[];
};

export default function WebsiteMenus({
    rows,
    filters,
    parentOptions,
    quickUrls,
}: Props) {
    return (
        <MasterCrudPage<Row>
            title="Menu Website"
            description="Menu navigasi situs sekolah. Selama kosong, situs memakai menu otomatis dari bagian yang sudah berisi."
            group="Website Sekolah"
            itemNoun="menu"
            rows={rows}
            filters={filters}
            searchPlaceholder="Cari nama menu atau tautan"
            urls={{
                index: WebsiteMenuController.index.url(),
                store: WebsiteMenuController.store.url(),
                update: (id) => WebsiteMenuController.update.url(id),
                destroy: (id) => WebsiteMenuController.destroy.url(id),
            }}
            columns={[
                {
                    key: 'label',
                    label: 'Nama menu',
                    render: (r) =>
                        r.parent_id ? (
                            <span className="pl-5 text-muted-foreground">
                                └ {r.label}
                            </span>
                        ) : (
                            <span className="font-medium">{r.label}</span>
                        ),
                },
                {
                    key: 'url',
                    label: 'Tautan',
                    render: (r) => (
                        <span className="font-mono text-xs">{r.url}</span>
                    ),
                },
                {
                    key: 'sort_order',
                    label: 'Urutan',
                    align: 'center',
                    render: (r) => r.sort_order,
                },
                {
                    key: 'status',
                    label: 'Status',
                    render: (r) =>
                        r.is_active ? (
                            <StatusBadge variant="success">Tampil</StatusBadge>
                        ) : (
                            <StatusBadge variant="muted">
                                Disembunyikan
                            </StatusBadge>
                        ),
                },
            ]}
            fields={[
                {
                    key: 'parent_id',
                    label: 'Letak menu',
                    type: 'select',
                    options: [
                        { value: '0', label: 'Menu utama' },
                        ...parentOptions.map((o) => ({
                            value: o.value,
                            label: `Sub-menu dari ${o.label}`,
                        })),
                    ],
                    wide: true,
                },
                { key: 'label', label: 'Nama menu', required: true },
                {
                    key: 'url',
                    label: 'Tautan',
                    required: true,
                    placeholder: `Mis. ${quickUrls.slice(0, 4).join(', ')}, /profil-sekolah`,
                },
                { key: 'sort_order', label: 'Urutan', type: 'number' },
                {
                    key: 'open_new_tab',
                    label: 'Cara membuka',
                    type: 'select',
                    options: [
                        { value: '0', label: 'Di tab yang sama' },
                        { value: '1', label: 'Di tab baru' },
                    ],
                },
                {
                    key: 'is_active',
                    label: 'Status',
                    type: 'select',
                    options: [
                        { value: '1', label: 'Tampil di situs' },
                        { value: '0', label: 'Disembunyikan' },
                    ],
                },
            ]}
            defaults={{
                parent_id: '0',
                label: '',
                url: '',
                sort_order: '0',
                open_new_tab: '0',
                is_active: '1',
            }}
            toForm={(r) => ({
                parent_id: r.parent_id ? String(r.parent_id) : '0',
                label: r.label,
                url: r.url,
                sort_order: String(r.sort_order),
                open_new_tab: r.open_new_tab ? '1' : '0',
                is_active: r.is_active ? '1' : '0',
            })}
            emptyDescription="Belum ada menu kustom. Situs memakai menu otomatis: Profil, Berita, Agenda, Galeri, Unduhan, dan Kontak sesuai isi yang ada."
        />
    );
}

WebsiteMenus.layout = masterLayout;
