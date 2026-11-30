import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    Copy,
    ExternalLink,
    ImageUp,
    Monitor,
    Plus,
    Smartphone,
    Tablet,
    Trash2,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import WebsitePageController from '@/actions/App/Http/Controllers/Admin/Website/WebsitePageController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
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
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';

type Block = { type: string } & Record<string, string>;
type Field = { key: string; label: string; kind: string; options: string[] };
type BlockType = { type: string; label: string; hint: string; fields: Field[] };
type Option = { value: string; label: string };

type Props = {
    page: {
        id: number | null;
        title: string;
        slug: string;
        unit_id: number | null;
        blocks: Block[];
        meta_description: string;
        meta_keywords: string;
        is_published: boolean;
    };
    blockTypes: BlockType[];
    imageBase: string;
    unitOptions: Option[];
};

const OPTION_LABELS: Record<string, string> = {
    right: 'Kanan',
    left: 'Kiri',
    center: 'Tengah',
    h2: 'Besar',
    h3: 'Sedang',
};

const DEVICES = [
    { key: 'desktop', label: 'Desktop', width: 1280, icon: Monitor },
    { key: 'tablet', label: 'Tablet', width: 768, icon: Tablet },
    { key: 'mobile', label: 'Ponsel', width: 390, icon: Smartphone },
] as const;

const slugify = (text: string) =>
    text
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 100);

const xsrf = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );

export default function WebsitePageEditor({
    page,
    blockTypes,
    imageBase,
    unitOptions,
}: Props) {
    const isHome = page.slug === 'beranda';
    const typeMap = Object.fromEntries(blockTypes.map((t) => [t.type, t]));
    const form = useForm({
        title: page.title,
        slug: page.slug,
        unit_id: page.unit_id ? String(page.unit_id) : '0',
        blocks: page.blocks,
        meta_description: page.meta_description,
        meta_keywords: page.meta_keywords,
        is_published: page.is_published,
    });
    const [slugTouched, setSlugTouched] = useState(page.id !== null);
    const [openBlock, setOpenBlock] = useState<number | null>(
        page.blocks.length > 0 ? 0 : null,
    );
    const [panel, setPanel] = useState<'blocks' | 'seo'>('blocks');
    const [picker, setPicker] = useState(page.blocks.length === 0);
    const [device, setDevice] =
        useState<(typeof DEVICES)[number]['key']>('desktop');
    const [previewHtml, setPreviewHtml] = useState('');
    const [uploading, setUploading] = useState<string | null>(null);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [deleting, setDeleting] = useState(false);
    const frameBox = useRef<HTMLDivElement>(null);
    const [boxWidth, setBoxWidth] = useState(800);

    const blocks = form.data.blocks;
    const setBlocks = (next: Block[]) => form.setData('blocks', next);

    // Pratinjau memakai templat situs asli; diperbarui 500 ms setelah perubahan terakhir.
    useEffect(() => {
        const timer = window.setTimeout(() => {
            fetch(WebsitePageController.preview.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'text/html',
                    'X-XSRF-TOKEN': xsrf(),
                },
                body: JSON.stringify({
                    title: form.data.title || 'Pratinjau',
                    blocks,
                    home: isHome,
                }),
            })
                .then((r) => (r.ok ? r.text() : Promise.reject(r.status)))
                .then(setPreviewHtml)
                .catch(() => undefined);
        }, 500);

        return () => window.clearTimeout(timer);
    }, [blocks, form.data.title, isHome]);

    useEffect(() => {
        const el = frameBox.current;
        if (!el) {
            return;
        }
        const observer = new ResizeObserver(([entry]) =>
            setBoxWidth(entry.contentRect.width),
        );
        observer.observe(el);

        return () => observer.disconnect();
    }, []);

    const deviceWidth = DEVICES.find((d) => d.key === device)?.width ?? 1280;
    const scale = Math.min(1, boxWidth / deviceWidth);

    const addBlock = (type: string) => {
        const def = typeMap[type];
        const block: Block = { type };
        def.fields.forEach((f) => {
            block[f.key] = f.kind === 'select' ? f.options[0] : '';
        });
        setBlocks([...blocks, block]);
        setOpenBlock(blocks.length);
        setPicker(false);
    };
    const move = (i: number, dir: -1 | 1) => {
        const j = i + dir;
        if (j < 0 || j >= blocks.length) {
            return;
        }
        const next = [...blocks];
        [next[i], next[j]] = [next[j], next[i]];
        setBlocks(next);
        setOpenBlock(j);
    };
    const update = (i: number, key: string, value: string) =>
        setBlocks(blocks.map((b, k) => (k === i ? { ...b, [key]: value } : b)));

    const upload = async (i: number, key: string, file: File) => {
        setUploading(`${i}-${key}`);
        setUploadError(null);
        const body = new FormData();
        body.append('image', file);
        try {
            const res = await fetch(WebsitePageController.uploadImage.url(), {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
                body,
            });
            const json = await res.json();
            if (!res.ok) {
                throw new Error(
                    json?.errors?.image?.[0] ??
                        json?.message ??
                        'Foto gagal diunggah.',
                );
            }
            update(i, key, json.path);
        } catch (e) {
            setUploadError(
                e instanceof Error ? e.message : 'Foto gagal diunggah.',
            );
        } finally {
            setUploading(null);
        }
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            unit_id: d.unit_id === '0' ? null : d.unit_id,
        }));
        if (page.id) {
            form.put(WebsitePageController.update.url(page.id), {
                preserveScroll: true,
            });
        } else {
            form.post(WebsitePageController.store.url());
        }
    };

    const blockErrors = Object.entries(form.errors).filter(([k]) =>
        k.startsWith('blocks'),
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Website Sekolah', href: '#' },
                { title: 'Halaman', href: WebsitePageController.index.url() },
                {
                    title: page.id
                        ? form.data.title || 'Halaman'
                        : 'Halaman baru',
                    href: '#',
                },
            ]}
        >
            <Head title={page.id ? `Susun: ${page.title}` : 'Halaman baru'} />
            <form onSubmit={submit} className="space-y-4">
                <PageHeader
                    title={
                        page.id
                            ? `Susun halaman: ${page.title}`
                            : isHome
                              ? 'Susun beranda'
                              : 'Halaman baru'
                    }
                    description={
                        isHome
                            ? 'Blok di sini tampil di bagian atas halaman depan. Berita, agenda, galeri, dan unduhan menyusul otomatis di bawahnya.'
                            : 'Tambahkan blok, isi teksnya, dan lihat hasilnya langsung di pratinjau.'
                    }
                    actions={
                        <>
                            {page.id && page.is_published && (
                                <Button asChild variant="outline">
                                    <a
                                        href={isHome ? '/' : `/${page.slug}`}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Lihat di situs
                                    </a>
                                </Button>
                            )}
                            <Button type="submit" disabled={form.processing}>
                                {form.data.is_published
                                    ? 'Simpan & tampilkan'
                                    : 'Simpan draf'}
                            </Button>
                        </>
                    }
                />

                <div className="grid gap-3 rounded-lg border border-border bg-card p-4 shadow-xs md:grid-cols-[1fr_1fr_12rem_12rem]">
                    <div className="grid gap-1.5">
                        <Label htmlFor="pg-title">Judul halaman</Label>
                        <Input
                            id="pg-title"
                            value={form.data.title}
                            onChange={(e) => {
                                form.setData('title', e.target.value);
                                if (!slugTouched && !isHome) {
                                    form.setData((d) => ({
                                        ...d,
                                        title: e.target.value,
                                        slug: slugify(e.target.value),
                                    }));
                                }
                            }}
                            required
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="pg-slug">Alamat halaman</Label>
                        <div className="flex items-center rounded-md border border-input bg-card pl-3 text-sm focus-within:ring-2 focus-within:ring-ring">
                            <span className="text-muted-foreground">/</span>
                            <input
                                id="pg-slug"
                                value={form.data.slug}
                                disabled={isHome}
                                onChange={(e) => {
                                    setSlugTouched(true);
                                    form.setData(
                                        'slug',
                                        slugify(e.target.value),
                                    );
                                }}
                                className="h-9 w-full bg-transparent px-1 outline-none disabled:text-muted-foreground"
                                required
                            />
                        </div>
                        <InputError message={form.errors.slug} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label>Unit</Label>
                        <Select
                            value={form.data.unit_id}
                            onValueChange={(v) => form.setData('unit_id', v)}
                        >
                            <SelectTrigger aria-label="Unit">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="0">Yayasan</SelectItem>
                                {unitOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label>Status</Label>
                        <Select
                            value={form.data.is_published ? '1' : '0'}
                            onValueChange={(v) =>
                                form.setData('is_published', v === '1')
                            }
                        >
                            <SelectTrigger aria-label="Status halaman">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="1">
                                    Tampil di situs
                                </SelectItem>
                                <SelectItem value="0">Draf</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-4 xl:grid-cols-[27rem_minmax(0,1fr)]">
                    <section className="min-w-0 space-y-3">
                        <div
                            className="flex gap-1 rounded-lg bg-muted p-1 text-sm"
                            role="tablist"
                        >
                            {(
                                [
                                    ['blocks', `Blok (${blocks.length})`],
                                    ['seo', 'Mesin pencari'],
                                ] as const
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    role="tab"
                                    aria-selected={panel === key}
                                    onClick={() => setPanel(key)}
                                    className={cn(
                                        'flex-1 rounded-md px-3 py-1.5 font-medium',
                                        panel === key
                                            ? 'bg-card shadow-xs'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>

                        {panel === 'seo' ? (
                            <div className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="pg-meta">
                                        Deskripsi singkat
                                    </Label>
                                    <Textarea
                                        id="pg-meta"
                                        rows={3}
                                        value={form.data.meta_description}
                                        onChange={(e) =>
                                            form.setData(
                                                'meta_description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Tampil di hasil Google.{' '}
                                        {form.data.meta_description.length}/160
                                        karakter disarankan.
                                    </p>
                                    <InputError
                                        message={form.errors.meta_description}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="pg-kw">Kata kunci</Label>
                                    <Input
                                        id="pg-kw"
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
                        ) : (
                            <div className="space-y-2">
                                {blockErrors.length > 0 && (
                                    <InputError message={blockErrors[0][1]} />
                                )}
                                {uploadError && (
                                    <InputError message={uploadError} />
                                )}
                                {blocks.map((block, i) => {
                                    const def = typeMap[block.type];
                                    if (!def) {
                                        return null;
                                    }
                                    const open = openBlock === i;
                                    const summary =
                                        block.title ||
                                        block.text ||
                                        block.name ||
                                        block.caption ||
                                        block.vision ||
                                        '';

                                    return (
                                        <div
                                            key={i}
                                            className={cn(
                                                'rounded-lg border bg-card shadow-xs',
                                                open
                                                    ? 'border-primary/40'
                                                    : 'border-border',
                                            )}
                                        >
                                            <div className="flex items-center gap-2 px-3 py-2">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setOpenBlock(
                                                            open ? null : i,
                                                        )
                                                    }
                                                    aria-expanded={open}
                                                    className="flex min-w-0 flex-1 items-center gap-2 text-left"
                                                >
                                                    <span className="grid size-6 shrink-0 place-items-center rounded bg-muted text-xs font-semibold tabular-nums">
                                                        {i + 1}
                                                    </span>
                                                    <span className="min-w-0">
                                                        <span className="block text-sm font-medium">
                                                            {def.label}
                                                        </span>
                                                        {summary && (
                                                            <span className="block truncate text-xs text-muted-foreground">
                                                                {summary}
                                                            </span>
                                                        )}
                                                    </span>
                                                    <ChevronDown
                                                        className={cn(
                                                            'ml-auto size-4 shrink-0 transition',
                                                            open &&
                                                                'rotate-180',
                                                        )}
                                                        strokeWidth={1.75}
                                                    />
                                                </button>
                                                <div className="flex shrink-0">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7"
                                                        aria-label="Naikkan blok"
                                                        disabled={i === 0}
                                                        onClick={() =>
                                                            move(i, -1)
                                                        }
                                                    >
                                                        <ArrowUp
                                                            className="size-4"
                                                            strokeWidth={1.75}
                                                        />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7"
                                                        aria-label="Turunkan blok"
                                                        disabled={
                                                            i ===
                                                            blocks.length - 1
                                                        }
                                                        onClick={() =>
                                                            move(i, 1)
                                                        }
                                                    >
                                                        <ArrowDown
                                                            className="size-4"
                                                            strokeWidth={1.75}
                                                        />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7"
                                                        aria-label="Gandakan blok"
                                                        onClick={() => {
                                                            setBlocks([
                                                                ...blocks.slice(
                                                                    0,
                                                                    i + 1,
                                                                ),
                                                                { ...block },
                                                                ...blocks.slice(
                                                                    i + 1,
                                                                ),
                                                            ]);
                                                            setOpenBlock(i + 1);
                                                        }}
                                                    >
                                                        <Copy
                                                            className="size-4"
                                                            strokeWidth={1.75}
                                                        />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7 text-destructive"
                                                        aria-label="Hapus blok"
                                                        onClick={() => {
                                                            setBlocks(
                                                                blocks.filter(
                                                                    (_, k) =>
                                                                        k !== i,
                                                                ),
                                                            );
                                                            setOpenBlock(null);
                                                        }}
                                                    >
                                                        <Trash2
                                                            className="size-4"
                                                            strokeWidth={1.75}
                                                        />
                                                    </Button>
                                                </div>
                                            </div>
                                            {open && (
                                                <div className="space-y-3 border-t border-border px-3 py-3">
                                                    {def.fields.length ===
                                                        0 && (
                                                        <p className="text-sm text-muted-foreground">
                                                            Blok ini tidak punya
                                                            isian.
                                                        </p>
                                                    )}
                                                    {def.fields.map((f) => {
                                                        const id = `b${i}-${f.key}`;
                                                        const value =
                                                            block[f.key] ?? '';

                                                        return (
                                                            <div
                                                                key={f.key}
                                                                className="grid gap-1.5"
                                                            >
                                                                <Label
                                                                    htmlFor={id}
                                                                >
                                                                    {f.label}
                                                                </Label>
                                                                {f.kind ===
                                                                'textarea' ? (
                                                                    <Textarea
                                                                        id={id}
                                                                        rows={
                                                                            f.key ===
                                                                                'message' ||
                                                                            f.key ===
                                                                                'text'
                                                                                ? 6
                                                                                : 3
                                                                        }
                                                                        value={
                                                                            value
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            update(
                                                                                i,
                                                                                f.key,
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                    />
                                                                ) : f.kind ===
                                                                  'select' ? (
                                                                    <Select
                                                                        value={
                                                                            value ||
                                                                            f
                                                                                .options[0]
                                                                        }
                                                                        onValueChange={(
                                                                            v,
                                                                        ) =>
                                                                            update(
                                                                                i,
                                                                                f.key,
                                                                                v,
                                                                            )
                                                                        }
                                                                    >
                                                                        <SelectTrigger
                                                                            id={
                                                                                id
                                                                            }
                                                                        >
                                                                            <SelectValue />
                                                                        </SelectTrigger>
                                                                        <SelectContent>
                                                                            {f.options.map(
                                                                                (
                                                                                    o,
                                                                                ) => (
                                                                                    <SelectItem
                                                                                        key={
                                                                                            o
                                                                                        }
                                                                                        value={
                                                                                            o
                                                                                        }
                                                                                    >
                                                                                        {OPTION_LABELS[
                                                                                            o
                                                                                        ] ??
                                                                                            o}
                                                                                    </SelectItem>
                                                                                ),
                                                                            )}
                                                                        </SelectContent>
                                                                    </Select>
                                                                ) : f.kind ===
                                                                  'image' ? (
                                                                    <div className="flex items-center gap-3">
                                                                        {value ? (
                                                                            <img
                                                                                src={`${imageBase}${value}`}
                                                                                alt=""
                                                                                className="h-16 w-20 rounded object-cover"
                                                                            />
                                                                        ) : (
                                                                            <span className="grid h-16 w-20 place-items-center rounded bg-muted text-muted-foreground">
                                                                                <ImageUp
                                                                                    className="size-5"
                                                                                    strokeWidth={
                                                                                        1.5
                                                                                    }
                                                                                />
                                                                            </span>
                                                                        )}
                                                                        <div className="grid gap-1">
                                                                            <Input
                                                                                id={
                                                                                    id
                                                                                }
                                                                                type="file"
                                                                                accept="image/jpeg,image/png,image/webp"
                                                                                disabled={
                                                                                    uploading !==
                                                                                    null
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    e
                                                                                        .target
                                                                                        .files?.[0] &&
                                                                                    upload(
                                                                                        i,
                                                                                        f.key,
                                                                                        e
                                                                                            .target
                                                                                            .files[0],
                                                                                    )
                                                                                }
                                                                            />
                                                                            <span className="text-xs text-muted-foreground">
                                                                                {uploading ===
                                                                                `${i}-${f.key}`
                                                                                    ? 'Mengunggah…'
                                                                                    : 'JPG, PNG, atau WebP sampai 8 MB.'}
                                                                                {value &&
                                                                                    uploading ===
                                                                                        null && (
                                                                                        <button
                                                                                            type="button"
                                                                                            className="ml-2 text-destructive underline"
                                                                                            onClick={() =>
                                                                                                update(
                                                                                                    i,
                                                                                                    f.key,
                                                                                                    '',
                                                                                                )
                                                                                            }
                                                                                        >
                                                                                            Hapus
                                                                                            foto
                                                                                        </button>
                                                                                    )}
                                                                            </span>
                                                                        </div>
                                                                    </div>
                                                                ) : (
                                                                    <Input
                                                                        id={id}
                                                                        value={
                                                                            value
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            update(
                                                                                i,
                                                                                f.key,
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        placeholder={
                                                                            f.kind ===
                                                                            'url'
                                                                                ? '/profil-sekolah atau https://...'
                                                                                : undefined
                                                                        }
                                                                    />
                                                                )}
                                                            </div>
                                                        );
                                                    })}
                                                    <p className="text-xs text-muted-foreground">
                                                        {def.hint}
                                                    </p>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}

                                {picker ? (
                                    <div className="rounded-lg border border-dashed border-border bg-card p-3">
                                        <p className="mb-2 text-sm font-medium">
                                            Pilih jenis blok
                                        </p>
                                        <div className="grid grid-cols-2 gap-2">
                                            {blockTypes.map((t) => (
                                                <button
                                                    key={t.type}
                                                    type="button"
                                                    onClick={() =>
                                                        addBlock(t.type)
                                                    }
                                                    className="rounded-md border border-border p-2.5 text-left hover:border-primary hover:bg-primary/5"
                                                >
                                                    <span className="block text-sm font-medium">
                                                        {t.label}
                                                    </span>
                                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                                        {t.hint}
                                                    </span>
                                                </button>
                                            ))}
                                        </div>
                                        {blocks.length > 0 && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="mt-2"
                                                onClick={() => setPicker(false)}
                                            >
                                                Batal
                                            </Button>
                                        )}
                                    </div>
                                ) : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-full"
                                        onClick={() => setPicker(true)}
                                    >
                                        <Plus
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Tambah blok
                                    </Button>
                                )}
                            </div>
                        )}

                        {page.id && !isHome && (
                            <Button
                                type="button"
                                variant="outline"
                                className="text-destructive"
                                onClick={() => setDeleting(true)}
                            >
                                Hapus halaman
                            </Button>
                        )}
                    </section>

                    <section className="min-w-0 space-y-2 xl:sticky xl:top-4 xl:self-start">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-medium">Pratinjau</p>
                            <div
                                className="flex gap-1 rounded-lg bg-muted p-1"
                                role="group"
                                aria-label="Ukuran layar pratinjau"
                            >
                                {DEVICES.map((d) => (
                                    <button
                                        key={d.key}
                                        type="button"
                                        aria-pressed={device === d.key}
                                        onClick={() => setDevice(d.key)}
                                        className={cn(
                                            'flex items-center gap-1.5 rounded-md px-2.5 py-1 text-sm',
                                            device === d.key
                                                ? 'bg-card font-medium shadow-xs'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        <d.icon
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        <span className="hidden sm:inline">
                                            {d.label}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>
                        <div
                            ref={frameBox}
                            className="overflow-hidden rounded-lg border border-border bg-muted"
                        >
                            <div
                                style={{ height: 760 * scale }}
                                className="flex justify-center"
                            >
                                <iframe
                                    title="Pratinjau halaman"
                                    srcDoc={previewHtml}
                                    sandbox="allow-same-origin"
                                    style={{
                                        width: deviceWidth,
                                        height: 760,
                                        transform: `scale(${scale})`,
                                        transformOrigin: 'top center',
                                    }}
                                    className="shrink-0 bg-white"
                                />
                            </div>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Pratinjau memakai tampilan situs yang sebenarnya.
                            Perubahan baru tersimpan setelah tombol Simpan
                            ditekan.
                        </p>
                    </section>
                </div>
            </form>

            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="Hapus halaman ini?"
                description={`Halaman "${page.title}" dan foto-fotonya dihapus. Tautan /${page.slug} tidak berlaku lagi.`}
                confirmLabel="Ya, hapus"
                variant="destructive"
                onConfirm={() =>
                    page.id &&
                    router.delete(WebsitePageController.destroy.url(page.id))
                }
            />
            <Link href={WebsitePageController.index.url()} className="sr-only">
                Kembali ke daftar halaman
            </Link>
        </StaffLayout>
    );
}

WebsitePageEditor.layout = (page: ReactNode) => page;
