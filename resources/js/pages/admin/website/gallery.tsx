import { Head, router, useForm } from '@inertiajs/react';
import { ImagePlus, PenLine, PlayCircle } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import WebsiteGalleryController from '@/actions/App/Http/Controllers/Admin/Website/WebsiteGalleryController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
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
    type: 'photo' | 'video';
    image_url: string | null;
    video_id: string | null;
};
type Props = {
    rows: PaginatedResource<Row>;
    filters: { unit: number | null };
    unitOptions: Option[];
};

const ALL = 'semua';

export default function WebsiteGallery({ rows, filters, unitOptions }: Props) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Row | null>(null);
    const [deleting, setDeleting] = useState<Row | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const form = useForm<{
        unit_id: string;
        title: string;
        type: 'photo' | 'video';
        photo: File | null;
        video_url: string;
    }>({ unit_id: '0', title: '', type: 'photo', photo: null, video_url: '' });

    const openForm = (row: Row | null) => {
        form.clearErrors();
        setEditing(row);
        setPreview(row?.image_url ?? null);
        form.setData({
            unit_id: row?.unit_id ? String(row.unit_id) : '0',
            title: row?.title ?? '',
            type: row?.type ?? 'photo',
            photo: null,
            video_url: row?.video_id ? `https://youtu.be/${row.video_id}` : '',
        });
        setOpen(true);
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(
            editing
                ? WebsiteGalleryController.update.url(editing.id)
                : WebsiteGalleryController.store.url(),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => setOpen(false),
            },
        );
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Website Sekolah', href: '#' },
                { title: 'Galeri', href: WebsiteGalleryController.index.url() },
            ]}
        >
            <Head title="Galeri" />
            <div className="space-y-4">
                <PageHeader
                    title="Galeri"
                    description="Foto dan video dokumentasi kegiatan yang tampil di situs. Foto diperkecil otomatis dan data lokasinya dibuang."
                    actions={
                        <Button onClick={() => openForm(null)}>
                            <ImagePlus className="size-4" strokeWidth={1.75} />
                            Tambah dokumentasi
                        </Button>
                    }
                />
                <Select
                    value={filters.unit ? String(filters.unit) : ALL}
                    onValueChange={(v) =>
                        router.get(
                            WebsiteGalleryController.index.url({
                                query: { unit: v === ALL ? undefined : v },
                            }),
                            {},
                            { preserveState: true, replace: true },
                        )
                    }
                >
                    <SelectTrigger
                        className="w-full sm:w-56"
                        aria-label="Saring unit"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>Semua unit</SelectItem>
                        {unitOptions.map((o) => (
                            <SelectItem key={o.value} value={o.value}>
                                {o.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                {rows.data.length === 0 ? (
                    <EmptyState
                        title="Galeri masih kosong"
                        description="Unggah foto kegiatan atau tempel tautan video YouTube. Galeri tampil di beranda setelah ada minimal tiga foto."
                    />
                ) : (
                    <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                        {rows.data.map((item) => (
                            <li
                                key={item.id}
                                className="overflow-hidden rounded-lg border border-border bg-card shadow-xs"
                            >
                                <div className="relative aspect-[4/3] bg-muted">
                                    <img
                                        src={
                                            item.type === 'video'
                                                ? `https://i.ytimg.com/vi/${item.video_id}/hqdefault.jpg`
                                                : (item.image_url ?? '')
                                        }
                                        alt=""
                                        loading="lazy"
                                        className="size-full object-cover"
                                    />
                                    {item.type === 'video' && (
                                        <PlayCircle
                                            className="absolute inset-0 m-auto size-10 text-white drop-shadow"
                                            strokeWidth={1.5}
                                        />
                                    )}
                                </div>
                                <div className="space-y-2 p-3">
                                    <p className="line-clamp-2 text-sm font-medium">
                                        {item.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.unit_name}
                                    </p>
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => openForm(item)}
                                        >
                                            <PenLine
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Ubah
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            className="text-destructive"
                                            onClick={() => setDeleting(item)}
                                        >
                                            Hapus
                                        </Button>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                {rows.meta.last_page > 1 && (
                    <p className="text-sm text-muted-foreground">
                        Halaman {rows.meta.current_page} dari{' '}
                        {rows.meta.last_page}.{' '}
                        {rows.meta.current_page < rows.meta.last_page && (
                            <button
                                type="button"
                                className="font-medium text-primary underline"
                                onClick={() =>
                                    router.get(
                                        WebsiteGalleryController.index.url({
                                            query: {
                                                unit: filters.unit ?? undefined,
                                                page:
                                                    rows.meta.current_page + 1,
                                            },
                                        }),
                                    )
                                }
                            >
                                Halaman berikutnya
                            </button>
                        )}
                    </p>
                )}
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={editing ? 'Ubah dokumentasi' : 'Tambah dokumentasi'}
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Simpan"
            >
                <div className="grid gap-2">
                    <Label htmlFor="g-title">Judul kegiatan</Label>
                    <Input
                        id="g-title"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        required
                    />
                    <InputError message={form.errors.title} />
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label>Jenis</Label>
                        <Select
                            value={form.data.type}
                            onValueChange={(v) =>
                                form.setData('type', v as 'photo' | 'video')
                            }
                        >
                            <SelectTrigger aria-label="Jenis dokumentasi">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="photo">Foto</SelectItem>
                                <SelectItem value="video">
                                    Video YouTube
                                </SelectItem>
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
                                <SelectItem value="0">
                                    Yayasan (semua unit)
                                </SelectItem>
                                {unitOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>
                {form.data.type === 'photo' ? (
                    <div className="grid gap-2">
                        <Label htmlFor="g-photo">
                            Foto
                            {editing ? ' (kosongkan bila tidak diganti)' : ''}
                        </Label>
                        {preview && (
                            <img
                                src={preview}
                                alt=""
                                className="h-32 w-full rounded object-cover"
                            />
                        )}
                        <Input
                            id="g-photo"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(e) => {
                                const file = e.target.files?.[0] ?? null;
                                form.setData('photo', file);
                                setPreview(
                                    file
                                        ? URL.createObjectURL(file)
                                        : (editing?.image_url ?? null),
                                );
                            }}
                        />
                        <InputError message={form.errors.photo} />
                    </div>
                ) : (
                    <div className="grid gap-2">
                        <Label htmlFor="g-video">Tautan video YouTube</Label>
                        <Input
                            id="g-video"
                            value={form.data.video_url}
                            onChange={(e) =>
                                form.setData('video_url', e.target.value)
                            }
                            placeholder="https://youtu.be/..."
                        />
                        <InputError message={form.errors.video_url} />
                    </div>
                )}
            </FormDialog>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Hapus dokumentasi ini?"
                description={`"${deleting?.title ?? ''}" dihapus dari galeri situs.`}
                confirmLabel="Ya, hapus"
                variant="destructive"
                onConfirm={() =>
                    deleting &&
                    router.delete(
                        WebsiteGalleryController.destroy.url(deleting.id),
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

WebsiteGallery.layout = (page: ReactNode) => page;
