import { Head, router, useForm } from '@inertiajs/react';
import { FileUp, PenLine } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import WebsiteDownloadController from '@/actions/App/Http/Controllers/Admin/Website/WebsiteDownloadController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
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
import StaffLayout from '@/layouts/staff-layout';
import type { PaginatedResource } from '@/types';

type Option = { value: string; label: string };
type Row = {
    id: number;
    unit_id: number | null;
    unit_name: string;
    title: string;
    category: string;
    category_label: string;
    file_name: string;
    file_size: number;
    is_published: boolean;
    download_count: number;
    url: string;
};
type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string; category: string | null };
    unitOptions: Option[];
    categoryOptions: Option[];
};

const size = (b: number) =>
    b >= 1048576
        ? `${(b / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB`
        : `${Math.max(1, Math.round(b / 1024))} KB`;

export default function WebsiteDownloads({
    rows,
    filters,
    unitOptions,
    categoryOptions,
}: Props) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Row | null>(null);
    const [deleting, setDeleting] = useState<Row | null>(null);
    const form = useForm<{
        unit_id: string;
        title: string;
        category: string;
        file: File | null;
        is_published: string;
    }>({
        unit_id: '0',
        title: '',
        category: 'admission',
        file: null,
        is_published: '1',
    });

    const openForm = (row: Row | null) => {
        form.clearErrors();
        setEditing(row);
        form.setData({
            unit_id: row?.unit_id ? String(row.unit_id) : '0',
            title: row?.title ?? '',
            category: row?.category ?? 'admission',
            file: null,
            is_published: row ? (row.is_published ? '1' : '0') : '1',
        });
        setOpen(true);
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(
            editing
                ? WebsiteDownloadController.update.url(editing.id)
                : WebsiteDownloadController.store.url(),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => setOpen(false),
            },
        );
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'title',
            label: 'Nama berkas',
            render: (r) => (
                <div>
                    <a href={r.url} className="font-medium hover:underline">
                        {r.title}
                    </a>
                    <div className="text-xs text-muted-foreground">
                        {r.file_name}, {size(r.file_size)}
                    </div>
                </div>
            ),
        },
        { key: 'category', label: 'Kategori', render: (r) => r.category_label },
        {
            key: 'unit',
            label: 'Unit',
            className: 'hidden @3xl:table-cell',
            render: (r) => r.unit_name,
        },
        {
            key: 'count',
            label: 'Diunduh',
            align: 'right',
            render: (r) => r.download_count.toLocaleString('id-ID'),
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) =>
                r.is_published ? (
                    <StatusBadge variant="success">Tampil</StatusBadge>
                ) : (
                    <StatusBadge variant="muted">Disembunyikan</StatusBadge>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex justify-center gap-2">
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
                    title: 'Unduhan',
                    href: WebsiteDownloadController.index.url(),
                },
            ]}
        >
            <Head title="Unduhan" />
            <div className="@container space-y-4">
                <PageHeader
                    title="Unduhan"
                    description="Brosur pendaftaran, kalender akademik, surat edaran, dan dokumen kesiswaan yang bisa diunduh bebas dari situs."
                    actions={
                        <Button onClick={() => openForm(null)}>
                            <FileUp className="size-4" strokeWidth={1.75} />
                            Unggah berkas
                        </Button>
                    }
                />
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
                    onPageChange={(page) =>
                        router.get(
                            WebsiteDownloadController.index.url({
                                query: {
                                    page,
                                    category: filters.category ?? undefined,
                                },
                            }),
                        )
                    }
                    empty={{
                        title: 'Belum ada berkas',
                        description:
                            'Unggah PDF, Word, Excel, atau ZIP sampai 10 MB. Berkas yang tampil bisa diunduh siapa saja.',
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={editing ? 'Ubah berkas' : 'Unggah berkas'}
                onSubmit={submit}
                processing={form.processing}
                submitLabel={editing ? 'Simpan' : 'Unggah'}
            >
                <div className="grid gap-2">
                    <Label htmlFor="d-title">Nama berkas</Label>
                    <Input
                        id="d-title"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        required
                    />
                    <InputError message={form.errors.title} />
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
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
                    <div className="grid gap-2">
                        <Label>Unit</Label>
                        <Select
                            value={form.data.unit_id}
                            onValueChange={(v) => form.setData('unit_id', v)}
                        >
                            <SelectTrigger aria-label="Unit">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="0">Semua unit</SelectItem>
                                {unitOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="d-file">
                        Berkas{editing ? ' (kosongkan bila tidak diganti)' : ''}
                    </Label>
                    <Input
                        id="d-file"
                        type="file"
                        accept=".pdf,.doc,.docx,.xls,.xlsx,.zip,.jpg,.jpeg,.png"
                        onChange={(e) =>
                            form.setData('file', e.target.files?.[0] ?? null)
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        PDF, Word, Excel, ZIP, atau gambar sampai 10 MB.
                    </p>
                    <InputError message={form.errors.file} />
                </div>
                <div className="grid gap-2">
                    <Label>Status</Label>
                    <Select
                        value={form.data.is_published}
                        onValueChange={(v) => form.setData('is_published', v)}
                    >
                        <SelectTrigger aria-label="Status">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="1">Tampil di situs</SelectItem>
                            <SelectItem value="0">Disembunyikan</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </FormDialog>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Hapus berkas ini?"
                description={`"${deleting?.title ?? ''}" dihapus dan tautan unduhnya tidak berlaku lagi.`}
                confirmLabel="Ya, hapus"
                variant="destructive"
                onConfirm={() =>
                    deleting &&
                    router.delete(
                        WebsiteDownloadController.destroy.url(deleting.id),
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

WebsiteDownloads.layout = (page: ReactNode) => page;
