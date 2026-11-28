import type { ReactNode } from 'react';
import BookCategoryController from '@/actions/App/Http/Controllers/Admin/BookCategoryController';
import { MasterCrudPage } from '@/components/app/master-crud-page';
import type { PaginatedResource } from '@/types';

type CategoryRow = {
    id: number;
    name: string;
    description: string;
    books_count: number;
};

type Props = {
    categories: PaginatedResource<CategoryRow>;
    filters: { search: string };
};

export default function BookCategoriesIndex({ categories, filters }: Props) {
    return (
        <MasterCrudPage<CategoryRow>
            title="Kategori Buku"
            description="Pengelompokan koleksi buku perpustakaan sekolah."
            group="Fasilitas"
            itemNoun="kategori buku"
            rows={categories}
            filters={filters}
            searchPlaceholder="Cari nama kategori..."
            columns={[
                {
                    key: 'name',
                    label: 'Nama Kategori',
                    render: (row) => (
                        <div>
                            <div className="font-medium text-foreground">
                                {row.name}
                            </div>
                            {row.description && (
                                <div className="text-xs text-muted-foreground">
                                    {row.description}
                                </div>
                            )}
                        </div>
                    ),
                },
                {
                    key: 'books_count',
                    label: 'Jumlah Judul',
                    align: 'center',
                    className: 'tabular-nums',
                    render: (row) => row.books_count,
                },
            ]}
            fields={[
                {
                    key: 'name',
                    label: 'Nama kategori',
                    required: true,
                    wide: true,
                },
                {
                    key: 'description',
                    label: 'Keterangan (opsional)',
                    type: 'textarea',
                    wide: true,
                },
            ]}
            urls={{
                index: BookCategoryController.index.url(),
                store: BookCategoryController.store.url(),
                update: (id) => BookCategoryController.update.url(id),
                destroy: (id) => BookCategoryController.destroy.url(id),
            }}
            toForm={(row) => ({
                name: row.name,
                description: row.description,
            })}
            defaults={{
                name: '',
                description: '',
            }}
            emptyDescription="Tambahkan kategori koleksi untuk katalog perpustakaan."
        />
    );
}

BookCategoriesIndex.layout = (page: ReactNode) => page;
