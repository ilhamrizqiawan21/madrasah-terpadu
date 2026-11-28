import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import WebsiteSeoController from '@/actions/App/Http/Controllers/Admin/Website/WebsiteSeoController';
import { PageHeader } from '@/components/app/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';

type Values = {
    site_title: string;
    meta_description: string;
    meta_keywords: string;
    whatsapp: string;
    google_verification: string;
    bing_verification: string;
    ga4_id: string;
};

type Props = {
    values: Values;
    preview: { name: string; url: string };
    sitemapUrl: string;
};

export default function WebsiteSeo({ values, preview, sitemapUrl }: Props) {
    const form = useForm<Values>(values);
    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.put(WebsiteSeoController.update.url(), { preserveScroll: true });
    };
    const field = (
        key: keyof Values,
        label: string,
        hint?: string,
        placeholder?: string,
    ) => (
        <div className="grid gap-2">
            <Label htmlFor={`seo-${key}`}>{label}</Label>
            <Input
                id={`seo-${key}`}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
                placeholder={placeholder}
            />
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={form.errors[key]} />
        </div>
    );
    const title = form.data.site_title || preview.name;
    const description =
        form.data.meta_description ||
        'Tulis deskripsi singkat agar hasil pencarian tidak memakai potongan acak dari halaman.';

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Website Sekolah', href: '#' },
                { title: 'SEO', href: WebsiteSeoController.edit.url() },
            ]}
        >
            <Head title="SEO" />
            <form onSubmit={submit} className="space-y-6">
                <PageHeader
                    title="SEO"
                    description="Cara situs tampil di Google dan ketika dibagikan, kode verifikasi mesin pencari, dan statistik pengunjung."
                    actions={
                        <Button type="submit" disabled={form.processing}>
                            Simpan pengaturan
                        </Button>
                    }
                />
                <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <div className="space-y-6">
                        <section className="space-y-4 rounded-lg border border-border bg-card p-5 shadow-xs">
                            <h2 className="font-semibold">Judul & deskripsi</h2>
                            {field(
                                'site_title',
                                'Judul situs',
                                'Nama yang tampil di tab peramban dan hasil pencarian. Kosongkan untuk memakai nama yayasan.',
                                preview.name,
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="seo-desc">
                                    Deskripsi situs
                                </Label>
                                <Textarea
                                    id="seo-desc"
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
                                    {form.data.meta_description.length}/160
                                    karakter disarankan.
                                </p>
                                <InputError
                                    message={form.errors.meta_description}
                                />
                            </div>
                            {field(
                                'meta_keywords',
                                'Kata kunci',
                                'Pisahkan dengan koma. Google tidak lagi memakainya untuk peringkat; berguna untuk mesin pencari lain.',
                            )}
                            {field(
                                'whatsapp',
                                'Nomor WhatsApp situs',
                                'Tombol WhatsApp di situs. Kosongkan untuk memakai telepon di Identitas Sekolah.',
                                '0812...',
                            )}
                        </section>
                        <section className="space-y-4 rounded-lg border border-border bg-card p-5 shadow-xs">
                            <h2 className="font-semibold">
                                Verifikasi & statistik
                            </h2>
                            {field(
                                'google_verification',
                                'Kode verifikasi Google Search Console',
                                'Isi bagian content dari tag meta google-site-verification.',
                            )}
                            {field(
                                'bing_verification',
                                'Kode verifikasi Bing Webmaster',
                            )}
                            {field(
                                'ga4_id',
                                'ID Google Analytics 4',
                                'Contoh G-ABC123XYZ. Skrip pelacak dipasang otomatis di semua halaman situs.',
                                'G-',
                            )}
                            <p className="text-sm text-muted-foreground">
                                Peta situs untuk Search Console:{' '}
                                <a
                                    href={sitemapUrl}
                                    className="font-medium text-primary underline"
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    {sitemapUrl}
                                </a>
                            </p>
                        </section>
                    </div>
                    <aside className="h-fit rounded-lg border border-border bg-card p-5 shadow-xs">
                        <h2 className="text-sm font-semibold text-muted-foreground">
                            Perkiraan tampilan di Google
                        </h2>
                        <div className="mt-3">
                            <p className="truncate text-xs text-muted-foreground">
                                {preview.url}
                            </p>
                            <p className="mt-1 text-lg leading-snug text-[#1a0dab]">
                                {title}
                            </p>
                            <p className="mt-1 line-clamp-3 text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </aside>
                </div>
            </form>
        </StaffLayout>
    );
}

WebsiteSeo.layout = (page: ReactNode) => page;
