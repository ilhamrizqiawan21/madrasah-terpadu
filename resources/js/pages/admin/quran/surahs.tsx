import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import SurahController from '@/actions/App/Http/Controllers/Admin/SurahController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type SurahRow = {
    id: number;
    number: number;
    name_latin: string;
    name_arabic: string;
    ayah_count: number;
    juz_start: number;
};

type Props = {
    surahs: PaginatedResource<SurahRow>;
    filters: {
        juz: number | null;
        search: string;
    };
};

const ALL_JUZ = 'semua';
const JUZ_OPTIONS = Array.from({ length: 30 }, (_, index) => index + 1);

export default function SurahsIndex({ surahs, filters }: Props) {
    const [search, setSearch] = useState(filters.search);

    const applyFilters = (next: {
        juz?: number | null;
        search?: string;
        page?: number;
    }): void => {
        const nextJuz = next.juz !== undefined ? next.juz : filters.juz;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            SurahController.index.url(),
            {
                juz: nextJuz ?? undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns: DataTableColumn<SurahRow>[] = [
        {
            key: 'number',
            label: 'No.',
            align: 'center',
            className: 'w-16 tabular-nums',
            render: (row) => row.number,
        },
        {
            key: 'name_latin',
            label: 'Nama Surat',
            render: (row) => (
                <span className="font-medium text-foreground">
                    {row.name_latin}
                </span>
            ),
        },
        {
            key: 'name_arabic',
            label: 'Arab',
            align: 'right',
            render: (row) => (
                <span className="font-arabic text-base" dir="rtl">
                    {row.name_arabic}
                </span>
            ),
        },
        {
            key: 'ayah_count',
            label: 'Jumlah Ayat',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => `${row.ayah_count} ayat`,
        },
        {
            key: 'juz_start',
            label: 'Juz Awal',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => `Juz ${row.juz_start}`,
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                { title: 'Daftar Surat', href: SurahController.index.url() },
            ]}
        >
            <Head title="Daftar Surat" />

            <div className="space-y-6">
                <PageHeader
                    title="Daftar Surat"
                    description="Rujukan 114 surat Al-Qur'an untuk target dan setoran tahfidz siswa."
                />

                <div className="flex flex-wrap items-center gap-3">
                    <Select
                        value={filters.juz ? String(filters.juz) : ALL_JUZ}
                        onValueChange={(value) =>
                            applyFilters({
                                juz: value === ALL_JUZ ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua juz" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_JUZ}>Semua juz</SelectItem>
                            {JUZ_OPTIONS.map((j) => (
                                <SelectItem key={j} value={String(j)}>
                                    Juz {j}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <form
                        className="flex flex-1 items-center gap-2 sm:max-w-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama atau nomor surat..."
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={surahs.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: surahs.meta.current_page,
                        lastPage: surahs.meta.last_page,
                        perPage: surahs.meta.per_page,
                        total: surahs.meta.total,
                        from: surahs.meta.from,
                        to: surahs.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    paginationPosition="both"
                    alwaysShowPagination
                    empty={{
                        title: 'Surat tidak ditemukan',
                        description:
                            'Ubah saringan juz atau kata kunci pencarian.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

SurahsIndex.layout = (page: ReactNode) => page;
