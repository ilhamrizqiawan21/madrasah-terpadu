import { Link } from '@inertiajs/react';
import { FileText, Tags } from 'lucide-react';
import CanteenCatalogController from '@/actions/App/Http/Controllers/Admin/CanteenCatalogController';
import CooperativeController from '@/actions/App/Http/Controllers/Admin/CooperativeController';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import type { PaginatedResource } from '@/types';

type Row = {
    id: number;
    unit_name: string;
    category_id: number;
    category_name: string;
    name: string;
    size: string;
    price: number;
    stock: number;
    is_active: boolean;
};

type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string; unit: number | null; category: number | null };
    unitOptions: MasterOption[];
    categoryOptions: MasterOption[];
    sizePresets: string[];
};

export default function CooperativeProducts({
    rows,
    filters,
    unitOptions,
    categoryOptions,
    sizePresets,
}: Props) {
    const pdfQuery = Object.fromEntries(
        Object.entries(filters).filter(([, v]) => v !== null && v !== ''),
    );

    return (
        <MasterCrudPage<Row>
            title="Produk Koperasi"
            description="Seragam per ukuran, atribut, buku, dan ATK beserta harga jual dan stok gudang."
            group="Fasilitas"
            itemNoun="barang"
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
            searchPlaceholder="Cari nama barang atau ukuran"
            headerActions={
                <>
                    <Button variant="outline" asChild>
                        <Link
                            href={CanteenCatalogController.categories.url({
                                query: { module: 'cooperative' },
                            })}
                        >
                            <Tags className="size-4" strokeWidth={1.75} />
                            Kategori barang
                        </Link>
                    </Button>
                    <Button variant="soft" asChild>
                        <a
                            href={CooperativeController.productsPdf.url({
                                query: pdfQuery,
                            })}
                        >
                            <FileText className="size-4" strokeWidth={1.75} />
                            Cetak daftar barang
                        </a>
                    </Button>
                </>
            }
            urls={{
                index: CooperativeController.products.url(),
                store: CooperativeController.storeProduct.url(),
                update: (id) => CooperativeController.updateProduct.url(id),
                destroy: (id) => CooperativeController.destroyProduct.url(id),
            }}
            columns={[
                {
                    key: 'name',
                    label: 'Nama barang / seragam',
                    render: (r) => (
                        <span className="font-medium">{r.name}</span>
                    ),
                },
                {
                    key: 'category',
                    label: 'Kategori',
                    render: (r) => r.category_name,
                },
                {
                    key: 'size',
                    label: 'Ukuran',
                    align: 'center',
                    render: (r) => r.size,
                },
                {
                    key: 'price',
                    label: 'Harga jual',
                    align: 'right',
                    render: (r) => <MoneyText amount={r.price} />,
                },
                {
                    key: 'stock',
                    label: 'Sisa stok',
                    align: 'center',
                    className: 'tabular-nums',
                    render: (r) =>
                        r.stock === 0 ? (
                            <StatusBadge variant="destructive">
                                Habis
                            </StatusBadge>
                        ) : r.stock <= 5 ? (
                            <StatusBadge variant="warning">
                                {r.stock} · menipis
                            </StatusBadge>
                        ) : (
                            r.stock
                        ),
                },
                {
                    key: 'status',
                    label: 'Status',
                    className: 'hidden @3xl:table-cell',
                    render: (r) =>
                        r.is_active ? (
                            <StatusBadge variant="success">Dijual</StatusBadge>
                        ) : (
                            <StatusBadge variant="muted">
                                Disembunyikan
                            </StatusBadge>
                        ),
                },
                {
                    key: 'unit',
                    label: 'Unit',
                    className: 'hidden @5xl:table-cell',
                    render: (r) => r.unit_name,
                },
            ]}
            fields={[
                {
                    key: 'product_category_id',
                    label: 'Kategori barang',
                    type: 'select',
                    options: categoryOptions,
                    wide: true,
                },
                {
                    key: 'name',
                    label: 'Nama barang / seragam / ATK',
                    placeholder: 'Contoh: Seragam Batik, Buku Tulis Folio',
                    required: true,
                    wide: true,
                },
                {
                    key: 'size',
                    label: 'Ukuran / satuan / varian',
                    placeholder: sizePresets.join(', '),
                    required: true,
                },
                {
                    key: 'price',
                    label: 'Harga jual (Rp)',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'stock',
                    label: 'Stok gudang',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'is_active',
                    label: 'Status',
                    type: 'select',
                    options: [
                        { value: '1', label: 'Dijual' },
                        { value: '0', label: 'Disembunyikan' },
                    ],
                },
            ]}
            defaults={{
                product_category_id: '',
                name: '',
                size: '',
                price: '',
                stock: '',
                is_active: '1',
            }}
            toForm={(r) => ({
                product_category_id: String(r.category_id),
                name: r.name,
                size: r.size,
                price: String(r.price),
                stock: String(r.stock),
                is_active: r.is_active ? '1' : '0',
            })}
            emptyDescription="Buat kategori barang (peruntukan Koperasi) dulu, lalu daftarkan barang beserta ukuran, harga, dan stoknya."
        />
    );
}

CooperativeProducts.layout = masterLayout;
