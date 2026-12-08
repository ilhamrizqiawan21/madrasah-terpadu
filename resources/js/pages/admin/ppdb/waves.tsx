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
import type { PublicStatus, WaveDetail } from '@/components/ppdb/wave/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatRupiah } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type ContactUnit = {
    code: string;
    label: string;
    contact_name: string;
    whatsapp: string;
};

type Contact = {
    school_whatsapp: string;
    units: ContactUnit[];
};

type Props = {
    canManage?: boolean;
    waves: PaginatedResource<WaveDetail>;
    publicStatuses: Record<PublicStatus, string>;
    contact: Contact;
    filters: { search: string; unit: number | null };
    unitOptions: MasterOption[];
    yearOptions: MasterOption[];
};

const STATUS_VARIANT: Record<PublicStatus, StatusBadgeVariant> = {
    open: 'success',
    upcoming: 'default',
    ended: 'muted',
    full: 'warning',
    closed: 'muted',
};

function period(w: WaveDetail): string {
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
    const initialContacts = Object.fromEntries(
        contact.units.map((u) => [
            u.code,
            { contact_name: u.contact_name, whatsapp: u.whatsapp },
        ]),
    );
    const form = useForm({
        contacts: initialContacts,
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <Phone />
                Kontak panitia
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                contentClassName="sm:max-w-xl"
                title="Kontak panitia PPDB"
                description={
                    contact.school_whatsapp
                        ? `Tampil di halaman PPDB situs bersama WhatsApp sekolah ${contact.school_whatsapp} (diatur di Website Sekolah › SEO).`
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
                <div className="space-y-4">
                    {contact.units.map((unit) => {
                        const value = form.data.contacts[unit.code] ?? {
                            contact_name: '',
                            whatsapp: '',
                        };

                        return (
                            <div
                                key={unit.code}
                                className="space-y-3 rounded-lg border border-border p-3"
                            >
                                <p className="text-sm font-semibold">
                                    {unit.label}
                                </p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor={`contact_${unit.code}_name`}
                                        >
                                            Nama narahubung
                                        </Label>
                                        <Input
                                            id={`contact_${unit.code}_name`}
                                            value={value.contact_name}
                                            maxLength={60}
                                            onChange={(e) =>
                                                form.setData('contacts', {
                                                    ...form.data.contacts,
                                                    [unit.code]: {
                                                        ...value,
                                                        contact_name:
                                                            e.target.value,
                                                    },
                                                })
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `contacts.${unit.code}.contact_name`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor={`contact_${unit.code}_whatsapp`}
                                        >
                                            Nomor WhatsApp panitia
                                        </Label>
                                        <Input
                                            id={`contact_${unit.code}_whatsapp`}
                                            inputMode="tel"
                                            value={value.whatsapp}
                                            maxLength={20}
                                            onChange={(e) =>
                                                form.setData('contacts', {
                                                    ...form.data.contacts,
                                                    [unit.code]: {
                                                        ...value,
                                                        whatsapp:
                                                            e.target.value,
                                                    },
                                                })
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `contacts.${unit.code}.whatsapp`
                                                ]
                                            }
                                        />
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </FormDialog>
        </>
    );
}

export default function PpdbWaves({
    canManage = true,
    waves,
    publicStatuses,
    contact,
    filters,
    unitOptions,
    yearOptions,
}: Props) {
    return (
        <MasterCrudPage<WaveDetail>
            title="Pengaturan PPDB"
            description="Buat gelombang pendaftaran, lalu tekan Atur untuk jadwal seleksi, uang pangkal, dan persyaratannya."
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
            canManage={canManage}
            headerActions={
                canManage ? <ContactDialog contact={contact} /> : null
            }
            searchPlaceholder="Cari nama gelombang"
            detailUrl={(w) => PpdbController.showWave.url(w.id)}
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
                                {w.unit}, {w.academic_year}
                            </div>
                            <div className="mt-1 @3xl:hidden">
                                <WaveStatus w={w} labels={publicStatuses} />
                            </div>
                        </div>
                    ),
                },
                {
                    key: 'opens_on',
                    label: 'Masa pendaftaran',
                    className: 'hidden @4xl:table-cell whitespace-nowrap',
                    render: (w) => period(w),
                },
                {
                    key: 'form_fee',
                    label: 'Biaya formulir',
                    className: 'hidden @4xl:table-cell whitespace-nowrap',
                    render: (w) =>
                        w.form_fee > 0 ? formatRupiah(w.form_fee) : 'Gratis',
                },
                {
                    key: 'applicants_count',
                    label: 'Pendaftar',
                    className: 'hidden @2xl:table-cell',
                    render: (w) => (
                        <span className="tabular-nums">
                            {w.applicants_count}
                        </span>
                    ),
                },
                {
                    key: 'quota',
                    label: 'Lulus / kuota',
                    className: 'hidden @2xl:table-cell',
                    render: (w) => (
                        <span className="tabular-nums">
                            {w.passed_count} / {w.quota}
                        </span>
                    ),
                },
                {
                    key: 'is_active',
                    label: 'Status',
                    className: 'hidden @3xl:table-cell',
                    render: (w) => <WaveStatus w={w} labels={publicStatuses} />,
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
                    label: 'Untuk tahun ajaran',
                    type: 'select',
                    options: yearOptions,
                    required: true,
                },
                {
                    key: 'name',
                    label: 'Nama gelombang',
                    placeholder: 'Contoh: Gelombang 1',
                    required: true,
                    wide: true,
                },
                { key: 'opens_on', label: 'Pendaftaran dibuka', type: 'date' },
                {
                    key: 'closes_on',
                    label: 'Pendaftaran ditutup',
                    type: 'date',
                },
                {
                    key: 'quota',
                    label: 'Kuota siswa diterima',
                    type: 'number',
                    required: true,
                },
                {
                    key: 'form_fee',
                    label: 'Biaya formulir (Rp)',
                    type: 'number',
                    required: true,
                },
            ]}
            defaults={{
                unit_id: filters.unit
                    ? String(filters.unit)
                    : (unitOptions[0]?.value ?? ''),
                academic_year_id: yearOptions[0]?.value ?? '',
                name: '',
                opens_on: '',
                closes_on: '',
                quota: '',
                form_fee: '',
                is_active: '1',
            }}
            toForm={() => ({})}
            emptyDescription="Buat gelombang agar calon siswa bisa mendaftar."
        />
    );
}

function WaveStatus({
    w,
    labels,
}: {
    w: WaveDetail;
    labels: Record<PublicStatus, string>;
}) {
    return w.announced_at ? (
        <StatusBadge variant="default">Hasil diumumkan</StatusBadge>
    ) : (
        <StatusBadge variant={STATUS_VARIANT[w.public_status]}>
            {labels[w.public_status]}
        </StatusBadge>
    );
}

PpdbWaves.layout = masterLayout;
