import type { ReactNode } from 'react';
import BookController from '@/actions/App/Http/Controllers/Admin/BookController';
import type { MasterOption } from '@/components/app/master-crud-page';
import { ExportButtons } from '@/components/app/export-buttons';
import { MasterCrudPage } from '@/components/app/master-crud-page';
import type { PaginatedResource } from '@/types';

type BookRow = {
    id: number;
    unit_id: number;
    unit_name: string;
    book_category_id: number;
    category_name: string;
    code: string;
    title: string;
    author: string;
    publisher: string;
    publish_year: number | null;
    isbn: string;
    stock: number;
    available_stock: number;
};

type Props = {
    books: PaginatedResource<BookRow>;
    filters: { search: string; unit: number | null; category: number | null };
    unitOptions: MasterOption[];
    categoryOptions: MasterOption[];
};

export default function BooksIndex({
    books,
    filters,
    unitOptions,
    categoryOptions,
}: Props) {
    return (
        <MasterCrudPage<BookRow>
            title="Katalog Buku"
            headerActions={<ExportButtons current />}
            description="Daftar koleksi buku perpustakaan beserta stok tersedia."
            group="Fasilitas"
            itemNoun="buku"
            rows={books}
            filters={filters}
            filterSelects={[
                {
                    key: 'unit',
                    label: 'Unit',
                    allLabel: 'Semua unit',
                    options: unitOptions,
                },
                {
                    key: 'category',
                    label: 'Kategori',
                    allLabel: 'Semua kategori',
                    options: categoryOptions,
                },
            ]}
            searchPlaceholder="Cari kode / judul / pengarang..."
            columns={[
                {
                    key: 'title',
                    label: 'Judul Buku',
                    render: (row) => (
                        <div>
                            <div className="font-medium text-foreground">
                                {row.title}
                            </div>
                            <div className="text-xs text-muted-foreground tabular-nums">
                                {row.code} · {row.unit_name} ·{' '}
                                {row.category_name}
                            </div>
                        </div>
                    ),
                },
                {
                    key: 'author',
                    label: 'Pengarang',
                    render: (row) =>
                        row.author || (
                            <span className="text-muted-foreground">—</span>
                        ),
                },
                {
                    key: 'stock',
                    label: 'Tersedia / Total',
                    align: 'center',
                    className: 'tabular-nums',
                    render: (row) => `${row.available_stock} / ${row.stock}`,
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
                    key: 'book_category_id',
                    label: 'Kategori buku',
                    type: 'select',
                    options: categoryOptions,
                    required: true,
                },
                {
                    key: 'code',
                    label: 'Kode buku',
                    required: true,
                },
                {
                    key: 'stock',
                    label: 'Stok total',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'title',
                    label: 'Judul buku',
                    required: true,
                    wide: true,
                },
                {
                    key: 'author',
                    label: 'Pengarang (opsional)',
                },
                {
                    key: 'publisher',
                    label: 'Penerbit (opsional)',
                },
            ]}
            urls={{
                index: BookController.index.url(),
                store: BookController.store.url(),
                update: (id) => BookController.update.url(id),
                destroy: (id) => BookController.destroy.url(id),
            }}
            toForm={(row) => ({
                unit_id: String(row.unit_id),
                book_category_id: String(row.book_category_id),
                code: row.code,
                title: row.title,
                author: row.author,
                publisher: row.publisher,
                stock: String(row.stock),
            })}
            defaults={{
                unit_id: unitOptions[0]?.value ?? '',
                book_category_id: categoryOptions[0]?.value ?? '',
                code: '',
                title: '',
                author: '',
                publisher: '',
                stock: '1',
            }}
            emptyDescription="Tambahkan koleksi buku agar dapat dipinjam oleh siswa."
        />
    );
}

BooksIndex.layout = (page: ReactNode) => page;
