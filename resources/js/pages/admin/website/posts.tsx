import { Head, router, useForm } from '@inertiajs/react';
import { ExternalLink, PenLine, Plus, Search } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useRef, useState } from 'react';
import WebsitePostController from '@/actions/App/Http/Controllers/Admin/Website/WebsitePostController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import type { PaginatedResource } from '@/types';
import { formatNumber } from '@/lib/format';

type Option = { value: string; label: string };

type Row = {
    id: number;
    title: string;
    slug: string;
    category: string;
    category_label: string;
    body: string;
    cover_url: string | null;
    meta_description: string | null;
    meta_keywords: string | null;
    author: string;
    views: number;
    published_at: string | null;
    status: 'draft' | 'scheduled' | 'published';
};

type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string; category: string | null };
    categoryOptions: Option[];
};

const ALL = 'semua';

type FormData = {
    title: string;
    category: string;
    body: string;
    cover: File | null;
    remove_cover: string;
    meta_description: string;
    meta_keywords: string;
    publish: 'draft' | 'now' | 'date';
    published_on: string;
};

export default function WebsitePosts({
    rows,
    filters,
    categoryOptions,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const timer = useRef<number | undefined>(undefined);
    const [editing, setEditing] = useState<Row | null>(null);
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState<Row | null>(null);
    const [coverPreview, setCoverPreview] = useState<string | null>(null);

    const form = useForm<FormData>({
        title: '',
        category: 'news',
        body: '',
        cover: null,
        remove_cover: '0',
        meta_description: '',
        meta_keywords: '',
        publish: 'now',
        published_on: '',
    });

    const visit = (next: {
        search?: string;
        category?: string | null;
        page?: number;
    }) =>
        router.get(
            WebsitePostController.index.url({
                query: {
                    search: (next.search ?? search).trim() || undefined,
                    category:
                        (next.category === undefined
                            ? filters.category
                            : next.category) ?? undefined,
                    page: next.page && next.page > 1 ? next.page : undefined,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const openForm = (row: Row | null) => {
        form.clearErrors();
        setEditing(row);
        setCoverPreview(row?.cover_url ?? null);
        form.setData({
            title: row?.title ?? '',
            category: row?.category ?? 'news',
            body: row?.body ?? '',
            cover: null,
            remove_cover: '0',
            meta_description: row?.meta_description ?? '',
            meta_keywords: row?.meta_keywords ?? '',
            publish: row
                ? row.status === 'draft'
                    ? 'draft'
                    : row.status === 'scheduled'
                      ? 'date'
                      : 'date'
                : 'now',
            published_on: row?.published_at ?? '',
        });
        setOpen(true);
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const url = editing
            ? WebsitePostController.update.url(editing.id)
            : WebsitePostController.store.url();
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'title',
            label: 'Judul',
            render: (r) => (
                <div className="flex items-center gap-3">
                    {r.cover_url ? (
                        <img
                            src={r.cover_url}
                            alt=""
                            className="h-12 w-16 shrink-0 rounded object-cover"
                        />
                    ) : (
                        <span className="h-12 w-16 shrink-0 rounded bg-muted" />
                    )}
                    <div className="min-w-0">
                        <div className="font-medium">{r.title}</div>
                        <div className="text-xs text-muted-foreground">
                            {r.category_label}, oleh {r.author}
                        </div>
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) =>
                r.status === 'draft' ? (
                    <StatusBadge variant="muted">Draf</StatusBadge>
                ) : r.status === 'scheduled' ? (
                    <StatusBadge variant="attention">
                        <span>
                            Terjadwal <DateText value={r.published_at} />
                        </span>
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="success">
                        <span>
                            Terbit <DateText value={r.published_at} />
                        </span>
                    </StatusBadge>
                ),
        },
        {
            key: 'views',
            label: 'Dibaca',
            align: 'right',
            className: 'hidden @3xl:table-cell',
            render: (r) => formatNumber(r.views),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-2">
                    {r.status === 'published' && (
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={`/berita/${r.slug}`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Lihat
                            </a>
                        </Button>
                    )}
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => openForm(r)}
                    >
                        <PenLine className="size-4" strokeWidth={1.75} />
                        Ubah
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        className="text-destructive"
                        onClick={() => setDeleting(r)}
                    >
                        Hapus
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Website Sekolah', href: '#' },
                {
                    title: 'Berita & Artikel',
                    href: WebsitePostController.index.url(),
                },
            ]}
        >
            <Head title="Berita & Artikel" />
            <div className="@container space-y-4">
                <PageHeader
                    title="Berita & Artikel"
                    description="Berita sekolah, prestasi siswa, dan pengumuman resmi. Simpan sebagai draf, terbitkan sekarang, atau jadwalkan tanggal terbit."
                    actions={
                        <Button onClick={() => openForm(null)}>
                            <Plus className="size-4" strokeWidth={1.75} />
                            Tulis berita
                        </Button>
                    }
                />

                <div className="flex flex-wrap gap-2">
                    <div className="relative w-full @3xl:w-72">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            strokeWidth={1.75}
                        />
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => {
                                const v = e.target.value;
                                setSearch(v);
                                window.clearTimeout(timer.current);
                                timer.current = window.setTimeout(
                                    () => visit({ search: v }),
                                    300,
                                );
                            }}
                            placeholder="Cari judul"
                            aria-label="Cari judul"
                            className="pl-9"
                        />
                    </div>
                    <Select
                        value={filters.category ?? ALL}
                        onValueChange={(v) =>
                            visit({ category: v === ALL ? null : v })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-48"
                            aria-label="Saring kategori"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua kategori</SelectItem>
                            {categoryOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    data={rows.data}
                    rowKey={(r) => r.id}
                    pagination={{
                        currentPage: rows.meta.current_page,
                        lastPage: rows.meta.last_page,
                        perPage: rows.meta.per_page,
                        total: rows.meta.total,
                        from: rows.meta.from,
                        to: rows.meta.to,
                    }}
                    onPageChange={(page) => visit({ page })}
                    empty={{
                        title: 'Belum ada berita',
                        description:
                            'Tulis berita pertama. Berita yang terbit tampil di beranda dan halaman Berita situs.',
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={editing ? 'Ubah berita' : 'Tulis berita'}
                onSubmit={submit}
                processing={form.processing}
                submitLabel={
                    form.data.publish === 'draft'
                        ? 'Simpan draf'
                        : form.data.publish === 'now'
                          ? 'Terbitkan'
                          : 'Simpan'
                }
                contentClassName="sm:max-w-3xl"
            >
                <div className="grid gap-4 sm:grid-cols-[1fr_12rem]">
                    <div className="grid gap-2">
                        <Label htmlFor="post-title">Judul</Label>
                        <Input
                            id="post-title"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-2">
                        <Label>Kategori</Label>
                        <Select
                            value={form.data.category}
                            onValueChange={(v) => form.setData('category', v)}
                        >
                            <SelectTrigger aria-label="Kategori">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {categoryOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="post-cover">Foto sampul</Label>
                    <div className="flex items-center gap-3">
                        {coverPreview && (
                            <img
                                src={coverPreview}
                                alt=""
                                className="h-16 w-24 rounded object-cover"
                            />
                        )}
                        <Input
                            id="post-cover"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(e) => {
                                const file = e.target.files?.[0] ?? null;
                                form.setData('cover', file);
                                form.setData('remove_cover', '0');
                                setCoverPreview(
                                    file
                                        ? URL.createObjectURL(file)
                                        : (editing?.cover_url ?? null),
                                );
                            }}
                        />
                        {coverPreview && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    form.setData('cover', null);
                                    form.setData('remove_cover', '1');
                                    setCoverPreview(null);
                                }}
                            >
                                Hapus foto
                            </Button>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        JPG, PNG, atau WebP sampai 6 MB. Foto diperkecil
                        otomatis dan data lokasinya dibuang.
                    </p>
                    <InputError message={form.errors.cover} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="post-body">Isi berita</Label>
                    <Textarea
                        id="post-body"
                        rows={12}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        required
                    />
                    <p className="text-xs text-muted-foreground">
                        Pisahkan paragraf dengan baris kosong. **tebal**,
                        *miring*, [teks tautan](https://...), daftar diawali "-
                        ", subjudul diawali "## ".
                    </p>
                    <InputError message={form.errors.body} />
                </div>

                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">
                        Penerbitan
                    </legend>
                    <div className="flex flex-wrap gap-2">
                        {(
                            [
                                ['now', 'Terbitkan sekarang'],
                                ['date', 'Pada tanggal'],
                                ['draft', 'Simpan sebagai draf'],
                            ] as const
                        ).map(([value, label]) => (
                            <Button
                                key={value}
                                type="button"
                                size="sm"
                                variant={
                                    form.data.publish === value
                                        ? 'soft'
                                        : 'outline'
                                }
                                aria-pressed={form.data.publish === value}
                                onClick={() => form.setData('publish', value)}
                            >
                                {label}
                            </Button>
                        ))}
                    </div>
                    {form.data.publish === 'date' && (
                        <DateInput
                            value={form.data.published_on}
                            onChange={(e) =>
                                form.setData('published_on', e.target.value)
                            }
                            className="w-44"
                            aria-label="Tanggal terbit"
                        />
                    )}
                    <InputError message={form.errors.published_on} />
                </fieldset>

                <details className="rounded-md border border-border p-3">
                    <summary className="cursor-pointer text-sm font-medium">
                        Mesin pencari (opsional)
                    </summary>
                    <div className="mt-3 grid gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="post-meta">Deskripsi singkat</Label>
                            <Textarea
                                id="post-meta"
                                rows={2}
                                value={form.data.meta_description}
                                onChange={(e) =>
                                    form.setData(
                                        'meta_description',
                                        e.target.value,
                                    )
                                }
                                placeholder="Kosongkan agar diambil dari awal isi berita"
                            />
                            <InputError
                                message={form.errors.meta_description}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="post-keywords">Kata kunci</Label>
                            <Input
                                id="post-keywords"
                                value={form.data.meta_keywords}
                                onChange={(e) =>
                                    form.setData(
                                        'meta_keywords',
                                        e.target.value,
                                    )
                                }
                                placeholder="Pisahkan dengan koma"
                            />
                        </div>
                    </div>
                </details>
            </FormDialog>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Hapus berita ini?"
                description={`"${deleting?.title ?? ''}" dihapus dari situs beserta foto sampulnya. Tindakan ini tidak bisa dibatalkan.`}
                confirmLabel="Ya, hapus"
                variant="destructive"
                onConfirm={() =>
                    deleting &&
                    router.delete(
                        WebsitePostController.destroy.url(deleting.id),
                        {
                            preserveScroll: true,
                            onSuccess: () => setDeleting(null),
                        },
                    )
                }
            />
        </StaffLayout>
    );
}

WebsitePosts.layout = (page: ReactNode) => page;
