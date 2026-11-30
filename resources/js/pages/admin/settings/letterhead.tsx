import { Head, useForm } from '@inertiajs/react';
import { FileText, ImageIcon, Type } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo } from 'react';
import LetterheadSettingController from '@/actions/App/Http/Controllers/Admin/LetterheadSettingController';
import { SettingsShell } from '@/components/app/settings-shell';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

type Mode = 'manual' | 'image';

type Props = {
    letterhead: {
        mode: Mode;
        line1: string | null;
        line2: string;
        line3: string | null;
        address: string | null;
        contact: string | null;
        signer_title: string;
        has_image: boolean;
        has_right_logo: boolean;
    };
    preview: {
        image: string | null;
        logo_left: string | null;
        logo_right: string | null;
        unit_name: string;
        city: string | null;
    };
    hasIdentityLogo: boolean;
    units: { id: number; name: string }[];
};

type FormData = {
    mode: Mode;
    line1: string;
    line2: string;
    line3: string;
    address: string;
    contact: string;
    signer_title: string;
    image: File | null;
    right_logo: File | null;
    remove_image: boolean;
    remove_right_logo: boolean;
};

const fill = (text: string, unit: string): string =>
    text.replaceAll('{unit}', unit);

export default function LetterheadSettings({
    letterhead,
    preview,
    hasIdentityLogo,
    units,
}: Props) {
    const form = useForm<FormData>({
        mode: letterhead.mode,
        line1: letterhead.line1 ?? '',
        line2: letterhead.line2,
        line3: letterhead.line3 ?? '',
        address: letterhead.address ?? '',
        contact: letterhead.contact ?? '',
        signer_title: letterhead.signer_title,
        image: null,
        right_logo: null,
        remove_image: false,
        remove_right_logo: false,
    });
    const d = form.data;

    const imagePreview = useMemo(
        () =>
            d.image
                ? URL.createObjectURL(d.image)
                : d.remove_image
                  ? null
                  : preview.image,
        [d.image, d.remove_image, preview.image],
    );
    const rightLogoPreview = useMemo(
        () =>
            d.right_logo
                ? URL.createObjectURL(d.right_logo)
                : d.remove_right_logo
                  ? null
                  : preview.logo_right,
        [d.right_logo, d.remove_right_logo, preview.logo_right],
    );

    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.post(LetterheadSettingController.update.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () =>
                form.setData((prev) => ({
                    ...prev,
                    image: null,
                    right_logo: null,
                    remove_image: false,
                    remove_right_logo: false,
                })),
        });
    };

    const field = (
        key: 'line1' | 'line2' | 'line3' | 'address' | 'contact',
        label: string,
        hint?: string,
    ) => (
        <div className="grid gap-1.5">
            <Label htmlFor={`kop-${key}`}>{label}</Label>
            <Input
                id={`kop-${key}`}
                value={d[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            />
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={form.errors[key]} />
        </div>
    );

    return (
        <SettingsShell
            title="Kop surat"
            description="Dipakai di semua laporan PDF/Excel, surat, kuitansi, slip, dan kartu."
            wide
        >
            <Head title="Kop surat" />

            <form onSubmit={submit} className="space-y-6" noValidate>
                <fieldset className="space-y-2">
                    <legend className="text-sm font-medium">Jenis kop</legend>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {(
                            [
                                {
                                    value: 'manual',
                                    icon: Type,
                                    title: 'Kop manual',
                                    text: 'Disusun dari data yang Anda isi dan logo sekolah.',
                                },
                                {
                                    value: 'image',
                                    icon: ImageIcon,
                                    title: 'Unggah gambar kop',
                                    text: 'Satu gambar kop jadi (PNG/JPG), dipasang selebar halaman.',
                                },
                            ] as const
                        ).map((o) => (
                            <button
                                key={o.value}
                                type="button"
                                aria-pressed={d.mode === o.value}
                                onClick={() => form.setData('mode', o.value)}
                                className={cn(
                                    'flex items-start gap-3 rounded-lg border bg-card p-4 text-left transition-colors',
                                    d.mode === o.value
                                        ? 'border-primary ring-2 ring-primary/25'
                                        : 'border-border hover:border-primary/40',
                                )}
                            >
                                <o.icon
                                    className="mt-0.5 size-5 shrink-0 text-primary"
                                    strokeWidth={1.75}
                                />
                                <span>
                                    <span className="block font-medium">
                                        {o.title}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {o.text}
                                    </span>
                                </span>
                            </button>
                        ))}
                    </div>
                </fieldset>

                {d.mode === 'manual' ? (
                    <div className="grid gap-4 rounded-lg border border-border bg-card p-4 sm:grid-cols-2">
                        {field('line1', 'Baris 1 (yayasan / instansi induk)')}
                        {field(
                            'line2',
                            'Baris 2 (nama sekolah)',
                            'Tulis {unit} untuk otomatis memakai nama unit dokumen, mis. "{unit} Amal Jaya".',
                        )}
                        {field(
                            'line3',
                            'Baris 3 (opsional)',
                            'Mis. "Terakreditasi A · NSM 111274010001 · NPSN 60727777".',
                        )}
                        {field('address', 'Alamat')}
                        {field(
                            'contact',
                            'Kontak',
                            'Mis. "Telp. 0405-123456 · Email: info@sekolah.sch.id".',
                        )}
                        <div className="grid gap-1.5">
                            <Label htmlFor="kop-right-logo">
                                Logo kanan (opsional)
                            </Label>
                            <Input
                                id="kop-right-logo"
                                type="file"
                                accept="image/png,image/jpeg"
                                onChange={(e) =>
                                    form.setData(
                                        'right_logo',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Mis. logo Kemenag. Logo kiri memakai logo di
                                Pengaturan Tampilan
                                {hasIdentityLogo ? '.' : ' (belum diunggah).'}
                            </p>
                            {letterhead.has_right_logo && !d.right_logo && (
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={d.remove_right_logo}
                                        onCheckedChange={(v) =>
                                            form.setData(
                                                'remove_right_logo',
                                                v === true,
                                            )
                                        }
                                    />
                                    Hapus logo kanan
                                </label>
                            )}
                            <InputError message={form.errors.right_logo} />
                        </div>
                    </div>
                ) : (
                    <div className="grid gap-1.5 rounded-lg border border-border bg-card p-4">
                        <Label htmlFor="kop-image">Gambar kop</Label>
                        <Input
                            id="kop-image"
                            type="file"
                            accept="image/png,image/jpeg"
                            onChange={(e) =>
                                form.setData(
                                    'image',
                                    e.target.files?.[0] ?? null,
                                )
                            }
                        />
                        <p className="text-xs text-muted-foreground">
                            PNG/JPG, lebar minimal 600 px (disarankan 2000 px),
                            maks 2 MB. Sertakan garis bawah kop di gambar.
                        </p>
                        {letterhead.has_image && !d.image && (
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={d.remove_image}
                                    onCheckedChange={(v) =>
                                        form.setData('remove_image', v === true)
                                    }
                                />
                                Hapus gambar kop
                            </label>
                        )}
                        <InputError message={form.errors.image} />
                    </div>
                )}

                <div className="grid gap-1.5 sm:max-w-md">
                    <Label htmlFor="kop-signer">Jabatan penanda tangan</Label>
                    <Input
                        id="kop-signer"
                        value={d.signer_title}
                        onChange={(e) =>
                            form.setData('signer_title', e.target.value)
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        Mis. "Kepala {'{unit}'}". Nama diambil dari akun Kepala
                        Unit di unit dokumen.
                    </p>
                    <InputError message={form.errors.signer_title} />
                </div>

                <section className="space-y-2">
                    <h2 className="text-sm font-medium">
                        Pratinjau ({preview.unit_name})
                    </h2>
                    <div className="rounded-lg border border-border bg-white p-6 text-black shadow-xs">
                        {d.mode === 'image' ? (
                            imagePreview ? (
                                <img
                                    src={imagePreview}
                                    alt="Pratinjau kop"
                                    className="w-full"
                                />
                            ) : (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    Belum ada gambar kop.
                                </p>
                            )
                        ) : (
                            <>
                                <div className="flex items-center gap-4">
                                    <div className="flex w-16 shrink-0 justify-start">
                                        {preview.logo_left && (
                                            <img
                                                src={preview.logo_left}
                                                alt=""
                                                className="h-16 w-auto"
                                            />
                                        )}
                                    </div>
                                    <div className="flex-1 text-center leading-snug">
                                        {d.line1 && (
                                            <div className="text-sm font-bold tracking-wide">
                                                {fill(
                                                    d.line1,
                                                    preview.unit_name,
                                                )}
                                            </div>
                                        )}
                                        <div className="text-xl font-bold tracking-wide text-[#12372a] uppercase">
                                            {fill(d.line2, preview.unit_name)}
                                        </div>
                                        {d.line3 && (
                                            <div className="text-xs font-bold">
                                                {fill(
                                                    d.line3,
                                                    preview.unit_name,
                                                )}
                                            </div>
                                        )}
                                        {d.address && (
                                            <div className="text-xs text-muted-foreground">
                                                {d.address}
                                            </div>
                                        )}
                                        {d.contact && (
                                            <div className="text-xs text-muted-foreground">
                                                {d.contact}
                                            </div>
                                        )}
                                    </div>
                                    <div className="flex w-16 shrink-0 justify-end">
                                        {rightLogoPreview && (
                                            <img
                                                src={rightLogoPreview}
                                                alt=""
                                                className="h-16 w-auto"
                                            />
                                        )}
                                    </div>
                                </div>
                                <div className="mt-2 border-t-[3px] border-[#12372a]" />
                                <div className="mt-0.5 border-t border-[#12372a]" />
                            </>
                        )}
                    </div>
                </section>

                <div className="flex flex-wrap items-center justify-end gap-2">
                    {units.length > 0 && (
                        <Button type="button" variant="outline" asChild>
                            <a
                                href={LetterheadSettingController.sample.url({
                                    query: { unit: units[0].id },
                                })}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileText
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Lihat contoh PDF
                            </a>
                        </Button>
                    )}
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        Simpan kop surat
                    </Button>
                </div>
                <p className="text-right text-xs text-muted-foreground">
                    Contoh PDF memakai kop yang sudah disimpan.
                </p>
            </form>
        </SettingsShell>
    );
}
