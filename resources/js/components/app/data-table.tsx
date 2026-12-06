import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { isValidElement } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

export type DataTableColumn<TData> = {
    key: string;
    label: string;
    align?: 'left' | 'right' | 'center';
    sortable?: boolean;
    className?: string;
    render: (row: TData) => ReactNode;
};

export type DataTablePagination = {
    currentPage: number;
    lastPage: number;
    perPage: number;
    total: number;
    from: number | null;
    to: number | null;
};

export type DataTableSort = {
    key: string;
    direction: 'asc' | 'desc';
};

type DataTableProps<TData> = {
    columns: DataTableColumn<TData>[];
    data: TData[];
    rowKey: (row: TData) => string | number;
    loading?: boolean;
    skeletonRows?: number;
    empty?: {
        title: string;
        description: string;
        action?: ReactNode;
    };
    sort?: DataTableSort;
    onSortChange?: (key: string, direction: 'asc' | 'desc') => void;
    pagination?: DataTablePagination;
    onPageChange?: (page: number) => void;
    paginationPosition?: 'bottom' | 'both';
    alwaysShowPagination?: boolean;
};

/** Kolom aksi tetap terlihat di kanan saat tabel lebar digulir ke samping (layar sedang/kecil). */
const STICKY_ACTIONS =
    'sticky right-0 z-[1] border-l border-border/70 shadow-[-8px_0_8px_-8px_rgb(0_0_0/0.18)]';
/** Latar padat sama dengan --table-header, agar kolom menempel tidak tembus. */
const STICKY_HEAD_BG = 'bg-table-header';
const STICKY_CELL_BG =
    'bg-card group-hover:bg-[color-mix(in_oklab,var(--primary)_3%,var(--card))]';

/**
 * Perataan sel mengikuti standar UI 03 (2026-11-30, menggantikan arahan "semua rata tengah"
 * 2026-11-29): nama & teks panjang rata kiri, uang rata kanan, selebihnya rata tengah.
 * Ditentukan di sini dari isi kolom, bukan dari `align` per halaman, agar seragam.
 * `align: 'left'` memaksa rata kiri; `align: 'right'` hanya menambah angka tabular.
 */
const TEXT_KEY =
    /(^|_)(name|title|student|description|notes?|reason|visitor|person|item|subject|material|participants|passengers|guardian|teacher|staff|activity)(_|$)/;
const TEXT_LABEL =
    /^(Nama|Siswa|Calon siswa|Pegawai|Guru|Wali|Pengguna|Pengunjung|Peminjam|Kegiatan|Judul|Keterangan|Uraian|Alasan|Deskripsi|Catatan|Barang|Buku|Rute|Aturan|Penawaran|Materi|Mata pelajaran|Pembina|Peserta|Produk|Menu)/;

function isTextColumn(col: { key: string; label: string }): boolean {
    return TEXT_KEY.test(col.key) || TEXT_LABEL.test(col.label);
}

function cellAlign(
    col: { key: string; label: string; align?: 'left' | 'right' | 'center' },
    content: ReactNode,
): string {
    if (col.key === 'actions') {
        return 'text-center';
    }

    if (isValidElement(content) && content.type === MoneyText) {
        return 'text-right tabular-nums';
    }

    if (col.align === 'left' || isTextColumn(col)) {
        return 'text-left';
    }

    return col.align === 'right' ? 'text-center tabular-nums' : 'text-center';
}

export function DataTable<TData>({
    columns,
    data,
    rowKey,
    loading = false,
    skeletonRows = 5,
    empty = {
        title: 'Belum ada data',
        description: 'Belum ada data yang sesuai untuk ditampilkan.',
    },
    sort,
    onSortChange,
    pagination,
    onPageChange,
    paginationPosition = 'both',
    alwaysShowPagination = false,
}: DataTableProps<TData>) {
    const toggleSort = (key: string): void => {
        if (!onSortChange) {
            return;
        }

        const nextDirection =
            sort?.key === key && sort.direction === 'asc' ? 'desc' : 'asc';
        onSortChange(key, nextDirection);
    };

    if (!loading && data.length === 0) {
        return (
            <EmptyState
                title={empty.title}
                description={empty.description}
                action={empty.action}
            />
        );
    }

    const hasPagination = Boolean(
        pagination &&
        onPageChange &&
        (alwaysShowPagination ? pagination.total > 0 : pagination.lastPage > 1),
    );

    return (
        <div className="space-y-3">
            {hasPagination &&
                pagination &&
                onPageChange &&
                paginationPosition === 'both' && (
                    <DataTablePaginationBar
                        pagination={pagination}
                        loading={loading}
                        onPageChange={onPageChange}
                    />
                )}

            <div className="overflow-x-auto rounded-lg border border-border bg-card shadow-xs">
                <table className="w-full border-collapse text-sm">
                    <thead>
                        <tr className="border-b border-border">
                            {columns.map((col) => {
                                const isSorted = sort?.key === col.key;

                                return (
                                    <th
                                        key={col.key}
                                        scope="col"
                                        className={cn(
                                            'px-3 py-2 text-center font-semibold whitespace-nowrap text-table-header-foreground',
                                            col.key === 'actions' &&
                                                cn(
                                                    STICKY_ACTIONS,
                                                    STICKY_HEAD_BG,
                                                ),
                                            col.className,
                                        )}
                                    >
                                        {col.sortable && onSortChange ? (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    toggleSort(col.key)
                                                }
                                                className="inline-flex items-center gap-1 rounded px-1 py-0.5 transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            >
                                                <span>{col.label}</span>
                                                {isSorted ? (
                                                    sort.direction === 'asc' ? (
                                                        <ArrowUp
                                                            className="size-3.5"
                                                            strokeWidth={1.75}
                                                        />
                                                    ) : (
                                                        <ArrowDown
                                                            className="size-3.5"
                                                            strokeWidth={1.75}
                                                        />
                                                    )
                                                ) : (
                                                    <ArrowUpDown
                                                        className="size-3.5 opacity-60"
                                                        strokeWidth={1.75}
                                                    />
                                                )}
                                            </button>
                                        ) : (
                                            col.label
                                        )}
                                    </th>
                                );
                            })}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {loading
                            ? Array.from({ length: skeletonRows }).map(
                                  (_, rowIndex) => (
                                      <tr key={`skeleton-${rowIndex}`}>
                                          {columns.map((col) => (
                                              <td
                                                  key={col.key}
                                                  className="px-3 py-2"
                                              >
                                                  <Skeleton className="h-4 w-full" />
                                              </td>
                                          ))}
                                      </tr>
                                  ),
                              )
                            : data.map((row) => (
                                  <tr
                                      key={rowKey(row)}
                                      className="group transition-colors hover:bg-primary/[0.03]"
                                  >
                                      {columns.map((col) => {
                                          const content = col.render(row);

                                          return (
                                              <td
                                                  key={col.key}
                                                  className={cn(
                                                      'px-3 py-2',
                                                      cellAlign(col, content),
                                                      col.key === 'actions' &&
                                                          cn(
                                                              STICKY_ACTIONS,
                                                              STICKY_CELL_BG,
                                                          ),
                                                      col.className,
                                                  )}
                                              >
                                                  {content}
                                              </td>
                                          );
                                      })}
                                  </tr>
                              ))}
                    </tbody>
                </table>
            </div>

            {hasPagination && pagination && onPageChange && (
                <DataTablePaginationBar
                    pagination={pagination}
                    loading={loading}
                    onPageChange={onPageChange}
                />
            )}
        </div>
    );
}

function DataTablePaginationBar({
    pagination,
    loading,
    onPageChange,
}: {
    pagination: DataTablePagination;
    loading: boolean;
    onPageChange: (page: number) => void;
}) {
    return (
        <div className="flex flex-col items-center justify-between gap-2 text-sm text-muted-foreground sm:flex-row">
            <div className="tabular-nums">
                Menampilkan {pagination.from ?? 0}–{pagination.to ?? 0} dari{' '}
                {pagination.total} data
            </div>
            <div className="flex items-center gap-1.5">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={pagination.currentPage <= 1 || loading}
                    onClick={() => onPageChange(pagination.currentPage - 1)}
                    aria-label="Halaman sebelumnya"
                >
                    <ChevronLeft className="size-4" strokeWidth={1.75} />
                    Sebelumnya
                </Button>
                <span className="px-2 tabular-nums">
                    {pagination.currentPage} / {pagination.lastPage}
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={
                        pagination.currentPage >= pagination.lastPage || loading
                    }
                    onClick={() => onPageChange(pagination.currentPage + 1)}
                    aria-label="Halaman berikutnya"
                >
                    Berikutnya
                    <ChevronRight className="size-4" strokeWidth={1.75} />
                </Button>
            </div>
        </div>
    );
}
