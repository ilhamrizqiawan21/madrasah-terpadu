import { useForm } from '@inertiajs/react';
import { Phone } from 'lucide-react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import { FormDialog } from '@/components/app/form-dialog';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatRupiah } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type Wave = {
    id: number;
    unit_id: number;
    unit: string;
    academic_year_id: number;
    academic_year: string;
    name: string;
    quota: number;
    form_fee: number;
    requirements: string | null;
    is_active: boolean;
    opens_on: string | null;
    closes_on: string | null;
    verification_deadline: string | null;
    test_schedule: string | null;
    announcement_on: string | null;
    contact: string | null;
    announced_at: string | null;
    show_scores: boolean;
    reregistration_deadline: string | null;
    public_status: PublicStatus;
    applicants_count: number;
    passed_count: number;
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
    {
        value: 'Gelombang 1 - Inden / Dini',
        label: 'Gelombang 1 - Inden / Dini',
    },
    { value: 'Gelombang 2 - Reguler', label: 'Gelombang 2 - Reguler' },
    {
        value: 'Gelombang 3 - Prestasi & Beasiswa',
        label: 'Gelombang 3 - Prestasi & Beasiswa',
    },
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
    return (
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
                        w.form_fee > 0 ? formatRupiah(w.form_fee) : 'Gratis',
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
                        <StatusBadge variant={STATUS_VARIANT[w.public_status]}>
                            {publicStatuses[w.public_status]}
                        </StatusBadge>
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
                name: WAVE_NAMES[1].value,
                quota: '100',
                form_fee: '250000',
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
    );
}

PpdbWaves.layout = masterLayout;
