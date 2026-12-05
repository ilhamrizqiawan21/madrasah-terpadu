import { router, useForm } from '@inertiajs/react';
import {
    BellRing,
    Megaphone,
    Phone,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import { FormDialog } from '@/components/app/form-dialog';
import type { StagedWaveItem } from '@/components/ppdb/staged-wave-dialog';
import { StagedWaveDialog } from '@/components/ppdb/staged-wave-dialog';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatRupiah } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type Wave = StagedWaveItem & {
    unit_id: number;
    academic_year_id: number;
    academic_year: string;
    quota: number;
    form_fee: number;
    min_age_months: number | null;
    max_age_months: number | null;
    requirements: string | null;
    is_active: boolean;
    opens_on: string | null;
    closes_on: string | null;
    verification_deadline: string | null;
    test_schedule: string | null;
    announcement_on: string | null;
    contact: string | null;
    show_scores: boolean;
    reregistration_deadline: string | null;
    public_status: PublicStatus;
    applicants_count: number;
    passed_count: number;
    pending_count: number;
    announcements: {
        id: number;
        title: string;
        body: string;
        published_at: string;
    }[];
};

type PublicStatus = 'open' | 'upcoming' | 'ended' | 'full' | 'closed';

type Contact = {
    contact_name: string;
    whatsapp: string;
    school_whatsapp: string;
};

type Props = {
    waves: PaginatedResource<Wave>;
    publicStatuses: Record<PublicStatus, string>;
    contact: Contact;
    filters: { search: string; unit: number | null };
    unitOptions: MasterOption[];
    yearOptions: MasterOption[];
};

const WAVE_NAMES: MasterOption[] = [
    { value: 'Reguler', label: 'Reguler' },
    { value: 'Zonasi', label: 'Zonasi' },
    { value: 'Prestasi', label: 'Prestasi' },
];

const STATUS_VARIANT: Record<PublicStatus, StatusBadgeVariant> = {
    open: 'success',
    upcoming: 'default',
    ended: 'muted',
    full: 'warning',
    closed: 'muted',
};

function period(w: Wave): string {
    if (w.opens_on && w.closes_on) {
        return `${formatDate(w.opens_on)} – ${formatDate(w.closes_on)}`;
    }
    if (w.opens_on) {
        return `Mulai ${formatDate(w.opens_on)}`;
    }
    if (w.closes_on) {
        return `Sampai ${formatDate(w.closes_on)}`;
    }

    return 'Tanpa batas tanggal';
}

function ContactDialog({ contact }: { contact: Contact }) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        contact_name: contact.contact_name,
        whatsapp: contact.whatsapp,
    });

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <Phone />
                Kontak panitia
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Kontak panitia PPDB"
                description={
                    contact.school_whatsapp
                        ? `Tampil di situs bersama WhatsApp sekolah ${contact.school_whatsapp}.`
                        : 'Tampil di halaman PPDB situs sekolah.'
                }
                processing={form.processing}
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(PpdbController.updateContact.url(), {
                        preserveScroll: true,
                        onSuccess: () => setOpen(false),
                    });
                }}
            >
                <div className="grid gap-2">
                    <Label htmlFor="contact_name">Nama narahubung</Label>
                    <Input
                        id="contact_name"
                        value={form.data.contact_name}
                        maxLength={60}
                        onChange={(e) =>
                            form.setData('contact_name', e.target.value)
                        }
                    />
                    <InputError message={form.errors.contact_name} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="ppdb_whatsapp">
                        Nomor WhatsApp panitia
                    </Label>
                    <Input
                        id="ppdb_whatsapp"
                        inputMode="tel"
                        value={form.data.whatsapp}
                        maxLength={20}
                        onChange={(e) =>
                            form.setData('whatsapp', e.target.value)
                        }
                    />
                    <InputError message={form.errors.whatsapp} />
                </div>
            </FormDialog>
        </>
    );
}

export default function PpdbWaves({
    waves,
    publicStatuses,
    contact,
    filters,
    unitOptions,
    yearOptions,
}: Props) {
    const [announcingWave, setAnnouncingWave] = useState<Wave | null>(null);
    const [boardWaveId, setBoardWaveId] = useState<number | null>(null);
    const [stagedWaveId, setStagedWaveId] = useState<number | null>(null);

    const announceForm = useForm({
        show_scores: false,
        reregistration_deadline: '',
    });
    const boardForm = useForm({
        title: '',
        body: '',
    });

    const boardWave =
        boardWaveId !== null
            ? (waves.data.find((w) => w.id === boardWaveId) ?? null)
            : null;
    const stagedWave =
        stagedWaveId !== null
            ? (waves.data.find((w) => w.id === stagedWaveId) ?? null)
            : null;

    const openAnnounce = (w: Wave): void => {
        setAnnouncingWave(w);
        announceForm.clearErrors();
        announceForm.setData({
            show_scores: w.show_scores,
            reregistration_deadline: w.reregistration_deadline ?? '',
        });
    };

    const openBoard = (w: Wave): void => {
        setBoardWaveId(w.id);
        boardForm.reset();
        boardForm.clearErrors();
    };

    return (
        <>
            <MasterCrudPage<Wave>
                title="Pengaturan PPDB"
                description="Gelombang pendaftaran per unit dan tahun ajaran: kuota penerimaan, biaya formulir, dan syarat berkas."
                group="Penerimaan Siswa"
                itemNoun="gelombang"
                rows={waves}
                filters={filters}
                filterSelects={[
                    {
                        key: 'unit',
                        label: 'Saring unit',
                        allLabel: 'Semua unit',
                        options: unitOptions,
                    },
                ]}
                headerActions={<ContactDialog contact={contact} />}
                searchPlaceholder="Cari nama gelombang"
                urls={{
                    index: PpdbController.waves.url(),
                    store: PpdbController.storeWave.url(),
                    update: (id) => PpdbController.updateWave.url(id),
                    destroy: (id) => PpdbController.destroyWave.url(id),
                }}
                columns={[
                    {
                        key: 'name',
                        label: 'Gelombang',
                        render: (w) => (
                            <div>
                                <div className="font-medium">{w.name}</div>
                                <div className="text-xs text-muted-foreground">
                                    {w.unit} · {w.academic_year}
                                </div>
                            </div>
                        ),
                    },
                    {
                        key: 'quota',
                        label: 'Kuota (lulus / kuota)',
                        align: 'right',
                        render: (w) => (
                            <span className="tabular-nums">
                                {w.passed_count} / {w.quota}
                            </span>
                        ),
                    },
                    {
                        key: 'applicants_count',
                        label: 'Pendaftar',
                        align: 'right',
                        render: (w) => (
                            <span className="tabular-nums">
                                {w.applicants_count}
                            </span>
                        ),
                    },
                    {
                        key: 'form_fee',
                        label: 'Biaya formulir',
                        align: 'right',
                        render: (w) =>
                            w.form_fee > 0
                                ? formatRupiah(w.form_fee)
                                : 'Gratis',
                    },
                    {
                        key: 'requirements',
                        label: 'Syarat berkas',
                        className: 'hidden @3xl:table-cell max-w-64',
                        render: (w) => (
                            <span className="text-xs text-muted-foreground">
                                {w.requirements ?? '—'}
                            </span>
                        ),
                    },
                    {
                        key: 'opens_on',
                        label: 'Masa pendaftaran',
                        className: 'hidden @2xl:table-cell',
                        render: (w) => (
                            <span className="text-sm tabular-nums">
                                {period(w)}
                            </span>
                        ),
                    },
                    {
                        key: 'is_active',
                        label: 'Status',
                        render: (w) => (
                            <div className="space-y-1">
                                <StatusBadge
                                    variant={STATUS_VARIANT[w.public_status]}
                                >
                                    {publicStatuses[w.public_status]}
                                </StatusBadge>
                                {w.announced_at ? (
                                    <div className="text-xs text-emerald-700 dark:text-emerald-400">
                                        Hasil diumumkan
                                    </div>
                                ) : null}
                            </div>
                        ),
                    },
                    {
                        key: 'portal_actions',
                        label: 'Pengumuman',
                        render: (w) => (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        w.announced_at ? 'outline' : 'default'
                                    }
                                    onClick={() => openAnnounce(w)}
                                >
                                    <BellRing className="size-3.5" />
                                    {w.announced_at ? 'Atur hasil' : 'Umumkan'}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => openBoard(w)}
                                >
                                    <Megaphone className="size-3.5" />
                                    Info ({w.announcements.length})
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setStagedWaveId(w.id)}
                                >
                                    <SlidersHorizontal className="size-3.5" />
                                    {w.flow === 'staged'
                                        ? 'Sesi & Syarat'
                                        : 'Alur'}
                                </Button>
                            </div>
                        ),
                    },
                ]}
                fields={[
                    {
                        key: 'unit_id',
                        label: 'Unit sekolah',
                        type: 'select',
                        options: unitOptions,
                        required: true,
                    },
                    {
                        key: 'academic_year_id',
                        label: 'Tahun ajaran PPDB',
                        type: 'select',
                        options: yearOptions,
                        required: true,
                    },
                    {
                        key: 'name',
                        label: 'Gelombang pendaftaran',
                        type: 'select',
                        options: WAVE_NAMES,
                        required: true,
                        wide: true,
                    },
                    {
                        key: 'quota',
                        label: 'Kuota maksimal penerimaan (siswa)',
                        type: 'number',
                        required: true,
                    },
                    {
                        key: 'form_fee',
                        label: 'Biaya pendaftaran formulir (Rp)',
                        type: 'number',
                        required: true,
                    },
                    {
                        key: 'min_age_years',
                        label: 'Usia minimal (tahun) per tanggal mulai tahun ajaran',
                        type: 'number',
                        placeholder: 'Kosongkan bila tanpa batas',
                    },
                    {
                        key: 'min_age_extra_months',
                        label: 'Tambahan bulan usia minimal (0–11)',
                        type: 'number',
                        placeholder: '0',
                    },
                    {
                        key: 'max_age_years',
                        label: 'Usia maksimal (tahun, sampai sebelum ulang tahun berikutnya)',
                        type: 'number',
                        placeholder: 'Kosongkan bila tanpa batas',
                    },
                    {
                        key: 'requirements',
                        label: 'Syarat: satu baris satu syarat, akhiri * bila wajib unggah, awali # bila info saja',
                        type: 'textarea',
                        placeholder:
                            '# Usia minimal 6 tahun\nKartu Keluarga *\nAkta Lahir *\nIjazah/SKL',
                        wide: true,
                    },
                    {
                        key: 'opens_on',
                        label: 'Tanggal buka',
                        type: 'date',
                    },
                    {
                        key: 'closes_on',
                        label: 'Tanggal tutup',
                        type: 'date',
                    },
                    {
                        key: 'verification_deadline',
                        label: 'Batas unggah & verifikasi berkas',
                        type: 'date',
                    },
                    {
                        key: 'announcement_on',
                        label: 'Rencana tanggal pengumuman',
                        type: 'date',
                    },
                    {
                        key: 'reregistration_deadline',
                        label: 'Batas konfirmasi daftar ulang',
                        type: 'date',
                    },
                    {
                        key: 'test_schedule',
                        label: 'Jadwal tes & wawancara (teks)',
                        placeholder: 'Sabtu, 13 Des · 08.00 · Ruang MI 1',
                        wide: true,
                    },
                    {
                        key: 'contact',
                        label: 'Narahubung panitia (tampil di portal)',
                        placeholder: 'Bu Nur · 0812-3456-7890 (WhatsApp)',
                        wide: true,
                    },
                    {
                        key: 'is_active',
                        label: 'Status pendaftaran',
                        type: 'select',
                        options: [
                            { value: '1', label: 'Dibuka' },
                            { value: '0', label: 'Ditutup' },
                        ],
                        required: true,
                    },
                ]}
                defaults={{
                    unit_id: filters.unit
                        ? String(filters.unit)
                        : (unitOptions[0]?.value ?? ''),
                    academic_year_id: yearOptions[0]?.value ?? '',
                    name: WAVE_NAMES[0].value,
                    quota: '100',
                    form_fee: '250000',
                    min_age_years: '',
                    min_age_extra_months: '',
                    max_age_years: '',
                    requirements: 'Kartu Keluarga, Akta Lahir, Ijazah/SKL',
                    opens_on: '',
                    closes_on: '',
                    verification_deadline: '',
                    announcement_on: '',
                    reregistration_deadline: '',
                    test_schedule: '',
                    contact: '',
                    is_active: '1',
                }}
                toForm={(w) => ({
                    unit_id: String(w.unit_id),
                    academic_year_id: String(w.academic_year_id),
                    name: w.name,
                    quota: String(w.quota),
                    form_fee: String(w.form_fee),
                    min_age_years:
                        w.min_age_months === null
                            ? ''
                            : String(Math.floor(w.min_age_months / 12)),
                    min_age_extra_months:
                        w.min_age_months === null
                            ? ''
                            : String(w.min_age_months % 12),
                    max_age_years:
                        w.max_age_months === null
                            ? ''
                            : String(Math.floor(w.max_age_months / 12)),
                    requirements: w.requirements ?? '',
                    opens_on: w.opens_on ?? '',
                    closes_on: w.closes_on ?? '',
                    verification_deadline: w.verification_deadline ?? '',
                    announcement_on: w.announcement_on ?? '',
                    reregistration_deadline: w.reregistration_deadline ?? '',
                    test_schedule: w.test_schedule ?? '',
                    contact: w.contact ?? '',
                    is_active: w.is_active ? '1' : '0',
                })}
                emptyDescription="Buat gelombang pendaftaran agar calon siswa bisa didaftarkan."
            />

            <FormDialog
                open={announcingWave !== null}
                onOpenChange={(isOpen) => {
                    if (!isOpen) {
                        setAnnouncingWave(null);
                    }
                }}
                title={`Umumkan hasil · ${announcingWave?.name ?? ''}`}
                description={
                    announcingWave && announcingWave.pending_count > 0
                        ? `Masih ada ${announcingWave.pending_count} pendaftar yang belum dinilai. Selesaikan penilaian di menu Hasil Seleksi terlebih dahulu.`
                        : 'Hasil seleksi akan langsung tampil di portal pendaftar dan notifikasi dikirim ke pendaftar serta wali.'
                }
                processing={announceForm.processing}
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!announcingWave) {
                        return;
                    }
                    announceForm.post(
                        PpdbController.announceWave.url(announcingWave.id),
                        {
                            preserveScroll: true,
                            onSuccess: () => setAnnouncingWave(null),
                        },
                    );
                }}
            >
                <div className="space-y-4">
                    <InputError
                        message={
                            (announceForm.errors as Record<string, string>).wave
                        }
                    />
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="wave-show-scores"
                            checked={announceForm.data.show_scores}
                            onCheckedChange={(checked) =>
                                announceForm.setData(
                                    'show_scores',
                                    checked === true,
                                )
                            }
                        />
                        <Label htmlFor="wave-show-scores">
                            Perlihatkan nilai tes &amp; wawancara ke pendaftar
                        </Label>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="wave-rereg-deadline">
                            Batas konfirmasi daftar ulang (opsional)
                        </Label>
                        <Input
                            id="wave-rereg-deadline"
                            type="date"
                            value={announceForm.data.reregistration_deadline}
                            onChange={(e) =>
                                announceForm.setData(
                                    'reregistration_deadline',
                                    e.target.value,
                                )
                            }
                        />
                        <InputError
                            message={
                                announceForm.errors.reregistration_deadline
                            }
                        />
                    </div>
                </div>
            </FormDialog>

            <Dialog
                open={boardWave !== null}
                onOpenChange={(isOpen) => {
                    if (!isOpen) {
                        setBoardWaveId(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-x-hidden overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            Pengumuman panitia · {boardWave?.name}
                        </DialogTitle>
                        <DialogDescription>
                            Tampil di menu Pengumuman seluruh pendaftar pada
                            gelombang ini.
                        </DialogDescription>
                    </DialogHeader>

                    {boardWave ? (
                        <div className="space-y-4">
                            <form
                                className="space-y-3 rounded-md border border-border p-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    boardForm.post(
                                        PpdbController.storeAnnouncement.url(
                                            boardWave.id,
                                        ),
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => boardForm.reset(),
                                        },
                                    );
                                }}
                            >
                                <div className="grid gap-1.5">
                                    <Label htmlFor="ann-title">
                                        Judul pengumuman
                                    </Label>
                                    <Input
                                        id="ann-title"
                                        value={boardForm.data.title}
                                        onChange={(e) =>
                                            boardForm.setData(
                                                'title',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Contoh: Jadwal daftar ulang"
                                        required
                                    />
                                    <InputError
                                        message={boardForm.errors.title}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="ann-body">
                                        Isi pengumuman
                                    </Label>
                                    <Textarea
                                        id="ann-body"
                                        rows={3}
                                        value={boardForm.data.body}
                                        onChange={(e) =>
                                            boardForm.setData(
                                                'body',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Daftar ulang tanggal 5–7 Jan di kantor MI pukul 08.00–12.00."
                                        required
                                    />
                                    <InputError
                                        message={boardForm.errors.body}
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={boardForm.processing}
                                >
                                    Terbitkan pengumuman
                                </Button>
                            </form>

                            {boardWave.announcements.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada pengumuman untuk gelombang ini.
                                </p>
                            ) : (
                                <ul className="divide-y rounded-md border">
                                    {boardWave.announcements.map((a) => (
                                        <li
                                            key={a.id}
                                            className="flex items-start justify-between gap-3 p-3 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium">
                                                    {a.title}
                                                </p>
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    {formatDate(a.published_at)}{' '}
                                                    · {a.body}
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Hapus pengumuman ${a.title}`}
                                                onClick={() =>
                                                    router.delete(
                                                        PpdbController.destroyAnnouncement.url(
                                                            a.id,
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4 text-destructive" />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    ) : null}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setBoardWaveId(null)}
                        >
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <StagedWaveDialog
                wave={stagedWave}
                onClose={() => setStagedWaveId(null)}
            />
        </>
    );
}

PpdbWaves.layout = masterLayout;
