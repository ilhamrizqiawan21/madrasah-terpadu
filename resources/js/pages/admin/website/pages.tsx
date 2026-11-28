import { Head, Link } from '@inertiajs/react';
import { ExternalLink, FilePlus2, House, PenLine } from 'lucide-react';
import type { ReactNode } from 'react';
import WebsitePageController from '@/actions/App/Http/Controllers/Admin/Website/WebsitePageController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';

type Row = {
    id: number;
    title: string;
    slug: string;
    unit_name: string;
    blocks_count: number;
    meta_description: string | null;
    is_published: boolean;
    is_home: boolean;
    url: string;
    updated_at: string | null;
};

export default function WebsitePages({
    rows,
    hasHome,
}: {
    rows: Row[];
    hasHome: boolean;
}) {
    const columns: DataTableColumn<Row>[] = [
        {
            key: 'title',
            label: 'Judul halaman',
            render: (r) => (
                <div>
                    <div className="flex items-center gap-1.5 font-medium">
                        {r.is_home && (
                            <House
                                className="size-4 text-primary"
                                strokeWidth={1.75}
                                aria-label="Beranda"
                            />
                        )}
                        {r.title}
                    </div>
                    <div className="font-mono text-xs text-muted-foreground">
                        {r.url}
                    </div>
                </div>
            ),
        },
        {
            key: 'blocks',
            label: 'Blok',
            align: 'center',
            render: (r) => r.blocks_count,
        },
        {
            key: 'meta',
            label: 'Deskripsi pencarian',
            className: 'hidden @4xl:table-cell max-w-xs',
            render: (r) => (
                <span className="line-clamp-2 text-muted-foreground">
                    {r.meta_description ?? 'Belum diisi'}
                </span>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) =>
                r.is_published ? (
                    <StatusBadge variant="success">Tampil</StatusBadge>
                ) : (
                    <StatusBadge variant="muted">Draf</StatusBadge>
                ),
        },
        {
            key: 'updated',
            label: 'Diubah',
            className: 'hidden @3xl:table-cell',
            render: (r) => <DateText value={r.updated_at} />,
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-2">
                    {r.is_published && (
                        <Button asChild size="sm" variant="outline">
                            <a href={r.url} target="_blank" rel="noreferrer">
                                <ExternalLink
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Lihat
                            </a>
                        </Button>
                    )}
                    <Button asChild size="sm" variant="outline">
                        <Link href={WebsitePageController.edit.url(r.id)}>
                            <PenLine className="size-4" strokeWidth={1.75} />
                            Susun
                        </Link>
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Website Sekolah', href: '#' },
                { title: 'Halaman', href: WebsitePageController.index.url() },
            ]}
        >
            <Head title="Halaman" />
            <div className="@container space-y-4">
                <PageHeader
                    title="Halaman"
                    description="Halaman situs disusun dari blok: profil, visi-misi, kontak, kebijakan, dan lainnya. Halaman Beranda mengisi bagian atas halaman depan."
                    actions={
                        <>
                            {!hasHome && (
                                <Button asChild variant="soft">
                                    <Link
                                        href={WebsitePageController.create.url({
                                            query: { beranda: 1 },
                                        })}
                                    >
                                        <House
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Susun beranda
                                    </Link>
                                </Button>
                            )}
                            <Button asChild>
                                <Link href={WebsitePageController.create.url()}>
                                    <FilePlus2
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Halaman baru
                                </Link>
                            </Button>
                        </>
                    }
                />
                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.id}
                    empty={{
                        title: 'Belum ada halaman',
                        description:
                            'Mulai dari Beranda, lalu Profil Sekolah dan Hubungi Kami. Kebijakan Privasi dan Kebijakan Pembayaran wajib ada bila pembayaran online dipakai.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

WebsitePages.layout = (page: ReactNode) => page;
