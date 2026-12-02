import { Head, router, useForm } from '@inertiajs/react';
import { Printer, UserPlus, X } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import { CameraCapture } from '@/components/app/camera-capture';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import { StudentSearch } from '@/components/app/student-search';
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
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';
import { formatNumber } from '@/lib/format';

type Option = { value: string; label: string };

type Applicant = {
    id: number;
    unit_id: number;
    ppdb_wave_id: number;
    registration_number: string;
    source: 'office' | 'online';
    nisn: string | null;
    name: string;
    gender: string;
    birth_place: string | null;
    birth_date: string | null;
    religion: string | null;
    family_card_number: string | null;
    address: string | null;
    father_name: string | null;
    father_occupation: string | null;
    mother_name: string | null;
    mother_occupation: string | null;
    parent_phone: string | null;
    guardian_type: 'father' | 'mother' | 'other';
    guardian_name: string | null;
    guardian_relation: string | null;
    guardian_phone: string | null;
    sibling_student_ids: string[];
    status: string;
    status_label: string;
    unit: string;
    wave: string;
    photo_url: string | null;
    documents: {
        id: number;
        requirement: string | null;
        name: string;
        size: number;
        url: string;
    }[];
    student_nis: string | null;
    whatsapp: string | null;
    guardian_display: string | null;
};

type Props = {
    applicants: PaginatedResource<Applicant>;
    filters: {
        unit_id: number | null;
        status: string;
        gender: string;
        search: string;
    };
    units: Option[];
    waves: (Option & { unit_id: number; requirements: string | null })[];
    statuses: Option[];
    relations: Option[];
    siblingOptions: Option[];
};

const statusVariant: Record<string, StatusBadgeVariant> = {
    registered: 'warning',
    paid: 'success',
    converted: 'default',
};

const RELIGIONS = [
    'Islam',
    'Kristen',
    'Katolik',
    'Hindu',
    'Buddha',
    'Konghucu',
];

const blank = (wave: string) => ({
    ppdb_wave_id: wave,
    registration_number: '',
    nisn: '',
    name: '',
    gender: 'L',
    birth_place: '',
    birth_date: '',
    religion: 'Islam',
    family_card_number: '',
    address: '',
    father_name: '',
    father_occupation: '',
    mother_name: '',
    mother_occupation: '',
    parent_phone: '',
    guardian_type: 'father' as Applicant['guardian_type'],
    guardian_name: '',
    guardian_relation: 'wali',
    guardian_phone: '',
    sibling_student_ids: [] as string[],
    photo: null as File | null,
});

type TextKey = Exclude<
    keyof ReturnType<typeof blank>,
    'photo' | 'sibling_student_ids' | 'guardian_type'
>;

export default function PpdbApplicants({
    applicants,
    filters,
    units,
    waves,
    statuses,
    relations,
    siblingOptions,
}: Props) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Applicant | null>(null);
    const [siblingQuery, setSiblingQuery] = useState('');
    const form = useForm(blank(waves[0]?.value ?? ''));

    const visit = (changes: Partial<Props['filters']>): void => {
        const query = { ...filters, ...changes };
        router.get(
            PpdbController.applicants.url(),
            Object.fromEntries(
                Object.entries(query).filter(
                    ([, v]) => v !== '' && v !== null && v !== undefined,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openCreate = (): void => {
        setEditing(null);
        form.clearErrors();
        form.setData(blank(waves[0]?.value ?? ''));
        setOpen(true);
    };

    const openEdit = (a: Applicant): void => {
        setEditing(a);
        form.clearErrors();
        form.setData({
            ...blank(String(a.ppdb_wave_id)),
            ...Object.fromEntries(
                Object.entries(a).map(([k, v]) => [k, v ?? '']),
            ),
            ppdb_wave_id: String(a.ppdb_wave_id),
            guardian_type: a.guardian_type,
            guardian_relation: a.guardian_relation ?? 'wali',
            sibling_student_ids: a.sibling_student_ids,
            photo: null,
        } as ReturnType<typeof blank>);
        setOpen(true);
    };

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        const url = editing
            ? PpdbController.updateApplicant.url(editing.id)
            : PpdbController.storeApplicant.url();
        form.transform((data) =>
            editing ? { ...data, _method: 'put' } : data,
        );
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    const field = (
        key: TextKey,
        label: string,
        props: Record<string, unknown> = {},
    ): ReactNode => (
        <div className="grid gap-1.5">
            <Label htmlFor={`pa-${key}`}>{label}</Label>
            <Input
                id={`pa-${key}`}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
                {...props}
            />
            <InputError message={form.errors[key]} />
        </div>
    );

    const selectedWave = waves.find((w) => w.value === form.data.ppdb_wave_id);
    const siblingMatches =
        siblingQuery.trim().length < 2
            ? []
            : siblingOptions
                  .filter(
                      (o) =>
                          !form.data.sibling_student_ids.includes(o.value) &&
                          o.label
                              .toLowerCase()
                              .includes(siblingQuery.toLowerCase()),
                  )
                  .slice(0, 6);

    const columns: DataTableColumn<Applicant>[] = [
        {
            key: 'name',
            label: 'Calon siswa',
            render: (a) => (
                <div className="flex items-center gap-3">
                    {a.photo_url ? (
                        <img
                            src={a.photo_url}
                            alt={`Foto ${a.name}`}
                            className="size-10 rounded-md object-cover"
                            loading="lazy"
                        />
                    ) : (
                        <div className="size-10 rounded-md bg-muted" />
                    )}
                    <div>
                        <div className="font-medium">{a.name}</div>
                        <div className="text-xs text-muted-foreground tabular-nums">
                            {a.registration_number} · {a.unit} · {a.wave}
                            {a.source === 'online' ? ' · daftar online' : ''}
                            {a.documents.length > 0
                                ? ` · ${a.documents.length} berkas`
                                : ''}
                        </div>
                    </div>
                </div>
            ),
        },
        {
            key: 'family_card_number',
            label: 'No. KK',
            className: 'hidden @3xl:table-cell tabular-nums',
            render: (a) => a.family_card_number ?? '—',
        },
        {
            key: 'guardian',
            label: 'Wali & WhatsApp',
            render: (a) => (
                <div className="text-sm">
                    <div>{a.guardian_display ?? '—'}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {a.whatsapp ?? '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status administrasi',
            render: (a) => (
                <div className="space-y-0.5">
                    <StatusBadge variant={statusVariant[a.status] ?? 'muted'}>
                        {a.status_label}
                    </StatusBadge>
                    {a.student_nis && (
                        <div className="text-xs text-muted-foreground">
                            NIS {a.student_nis}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (a) =>
                a.status === 'converted' ? (
                    <span className="text-xs text-muted-foreground">—</span>
                ) : (
                    <RowActions
                        itemName={a.name}
                        onEdit={() => openEdit(a)}
                        onDelete={
                            a.status === 'registered'
                                ? () =>
                                      router.delete(
                                          PpdbController.destroyApplicant.url(
                                              a.id,
                                          ),
                                          { preserveScroll: true },
                                      )
                                : undefined
                        }
                        deleteTitle="Hapus data pendaftar?"
                        deleteDescription={`${a.name} dihapus dari daftar pendaftar PPDB.`}
                    />
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Data Pendaftar',
                    href: PpdbController.applicants(),
                },
            ]}
        >
            <Head title="Data Pendaftar PPDB" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Data Pendaftar"
                    description="Calon siswa baru per gelombang, lengkap dengan data keluarga dan status administrasi."
                    actions={
                        <>
                            <ExportButtons current />
                            {
                                <>
                                    <Button
                                        type="button"
                                        variant="soft"
                                        onClick={() => window.print()}
                                    >
                                        <Printer
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Cetak pendaftar
                                    </Button>
                                    <Button
                                        type="button"
                                        onClick={openCreate}
                                        disabled={waves.length === 0}
                                    >
                                        <UserPlus
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Tambah calon siswa
                                    </Button>
                                </>
                            }
                        </>
                    }
                />

                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    <StudentSearch
                        value={filters.search}
                        className="w-full sm:max-w-xs"
                    />
                    <FilterSelect
                        label="Saring unit"
                        all="Semua unit"
                        value={filters.unit_id ? String(filters.unit_id) : ''}
                        options={units}
                        onChange={(v) =>
                            visit({ unit_id: v ? Number(v) : null })
                        }
                    />
                    <FilterSelect
                        label="Saring status administrasi"
                        all="Semua status"
                        value={filters.status}
                        options={statuses}
                        onChange={(v) => visit({ status: v })}
                    />
                    <FilterSelect
                        label="Saring jenis kelamin"
                        all="Semua jenis kelamin"
                        value={filters.gender}
                        options={[
                            { value: 'L', label: 'Laki-laki' },
                            { value: 'P', label: 'Perempuan' },
                        ]}
                        onChange={(v) => visit({ gender: v })}
                    />
                </div>

                <DataTable
                    columns={columns}
                    data={applicants.data}
                    pagination={{
                        currentPage: applicants.meta.current_page,
                        lastPage: applicants.meta.last_page,
                        perPage: applicants.meta.per_page,
                        total: applicants.meta.total,
                        from: applicants.meta.from,
                        to: applicants.meta.to,
                    }}
                    onPageChange={(page) =>
                        router.get(
                            PpdbController.applicants.url(),
                            {
                                ...Object.fromEntries(
                                    new URLSearchParams(window.location.search),
                                ),
                                page,
                            },
                            { preserveState: true, preserveScroll: true },
                        )
                    }
                    rowKey={(a) => a.id}
                    empty={{
                        title: 'Belum ada calon siswa',
                        description:
                            waves.length === 0
                                ? 'Buat gelombang dulu di Pengaturan PPDB.'
                                : 'Tambahkan calon siswa yang mendaftar.',
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={
                    editing
                        ? `Ubah pendaftar · ${editing.registration_number}`
                        : 'Pendaftaran calon siswa baru'
                }
                description="Nomor pendaftaran dibuat otomatis bila dikosongkan dan menjadi NIS saat dikonversi."
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Simpan pendaftar"
                contentClassName="sm:max-w-3xl"
            >
                <div className="space-y-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="pa-wave">Gelombang pendaftaran</Label>
                        <Select
                            value={form.data.ppdb_wave_id}
                            onValueChange={(v) =>
                                form.setData('ppdb_wave_id', v)
                            }
                        >
                            <SelectTrigger id="pa-wave">
                                <SelectValue placeholder="Pilih gelombang" />
                            </SelectTrigger>
                            <SelectContent>
                                {waves.map((w) => (
                                    <SelectItem key={w.value} value={w.value}>
                                        {w.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {selectedWave?.requirements && (
                            <p className="text-xs text-muted-foreground">
                                Syarat berkas: {selectedWave.requirements}
                            </p>
                        )}
                        <InputError message={form.errors.ppdb_wave_id} />
                    </div>

                    <Section title="1. Identitas calon siswa">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {field(
                                'registration_number',
                                'No. pendaftaran (opsional)',
                                { placeholder: 'Otomatis, mis. MI-0001' },
                            )}
                            {field('nisn', 'NISN', {
                                inputMode: 'numeric',
                                maxLength: 10,
                            })}
                        </div>
                        {field('name', 'Nama lengkap sesuai akta', {
                            required: true,
                            maxLength: 100,
                        })}
                        <div className="grid gap-4 sm:grid-cols-3">
                            <SimpleSelect
                                id="pa-gender"
                                label="Jenis kelamin"
                                value={form.data.gender}
                                options={[
                                    { value: 'L', label: 'Laki-laki' },
                                    { value: 'P', label: 'Perempuan' },
                                ]}
                                onChange={(v) => form.setData('gender', v)}
                                error={form.errors.gender}
                            />
                            {field('birth_place', 'Tempat lahir')}
                            <div className="grid gap-1.5">
                                <Label htmlFor="pa-birth_date">
                                    Tanggal lahir
                                </Label>
                                <DateInput
                                    id="pa-birth_date"
                                    value={form.data.birth_date}
                                    onChange={(e) =>
                                        form.setData(
                                            'birth_date',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.birth_date} />
                            </div>
                        </div>
                        <SimpleSelect
                            id="pa-religion"
                            label="Agama"
                            value={form.data.religion}
                            options={RELIGIONS.map((r) => ({
                                value: r,
                                label: r,
                            }))}
                            onChange={(v) => form.setData('religion', v)}
                            error={form.errors.religion}
                        />
                    </Section>

                    <Section title="2. Kartu keluarga & alamat">
                        {field('family_card_number', 'No. Kartu Keluarga', {
                            inputMode: 'numeric',
                            maxLength: 16,
                        })}
                        {field('address', 'Alamat sesuai KK', {
                            maxLength: 255,
                        })}
                    </Section>

                    <Section title="3. Orang tua kandung">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {field('father_name', 'Nama ayah')}
                            {field('father_occupation', 'Pekerjaan ayah')}
                            {field('mother_name', 'Nama ibu')}
                            {field('mother_occupation', 'Pekerjaan ibu')}
                        </div>
                        {field('parent_phone', 'No. HP / WhatsApp orang tua', {
                            inputMode: 'tel',
                            placeholder: '08…',
                        })}
                    </Section>

                    <Section title="4. Penanggung jawab / wali">
                        <SimpleSelect
                            id="pa-guardian-type"
                            label="Penanggung jawab"
                            value={form.data.guardian_type}
                            options={[
                                { value: 'father', label: 'Sama dengan ayah' },
                                { value: 'mother', label: 'Sama dengan ibu' },
                                {
                                    value: 'other',
                                    label: 'Wali lain (paman, kakek, dll.)',
                                },
                            ]}
                            onChange={(v) =>
                                form.setData(
                                    'guardian_type',
                                    v as Applicant['guardian_type'],
                                )
                            }
                        />
                        {form.data.guardian_type === 'other' && (
                            <div className="grid gap-4 sm:grid-cols-3">
                                {field('guardian_name', 'Nama wali')}
                                <SimpleSelect
                                    id="pa-guardian-rel"
                                    label="Hubungan"
                                    value={form.data.guardian_relation}
                                    options={relations}
                                    onChange={(v) =>
                                        form.setData('guardian_relation', v)
                                    }
                                    error={form.errors.guardian_relation}
                                />
                                {field('guardian_phone', 'No. HP wali', {
                                    inputMode: 'tel',
                                })}
                            </div>
                        )}
                        <p className="text-xs text-muted-foreground">
                            Saat dikonversi menjadi siswa, akun wali dibuat dari
                            nama dan nomor HP penanggung jawab. Bila nomor itu
                            sudah punya akun, anak langsung ditautkan.
                        </p>
                    </Section>

                    <Section title="5. Saudara yang bersekolah di yayasan">
                        {form.data.sibling_student_ids.length > 0 && (
                            <ul className="flex flex-wrap gap-2">
                                {form.data.sibling_student_ids.map((id) => (
                                    <li
                                        key={id}
                                        className="flex items-center gap-1 rounded-md bg-muted px-2 py-1 text-sm"
                                    >
                                        {siblingOptions.find(
                                            (o) => o.value === id,
                                        )?.label ?? id}
                                        <button
                                            type="button"
                                            aria-label="Hapus saudara"
                                            onClick={() =>
                                                form.setData(
                                                    'sibling_student_ids',
                                                    form.data.sibling_student_ids.filter(
                                                        (s) => s !== id,
                                                    ),
                                                )
                                            }
                                        >
                                            <X className="size-3.5" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <Input
                            value={siblingQuery}
                            onChange={(e) => setSiblingQuery(e.target.value)}
                            placeholder="Ketik nama atau NIS saudara"
                            aria-label="Cari saudara"
                        />
                        {siblingMatches.length > 0 && (
                            <ul className="divide-y divide-border rounded-md border border-border">
                                {siblingMatches.map((o) => (
                                    <li key={o.value}>
                                        <button
                                            type="button"
                                            className="w-full px-3 py-2 text-left text-sm hover:bg-muted"
                                            onClick={() => {
                                                form.setData(
                                                    'sibling_student_ids',
                                                    [
                                                        ...form.data
                                                            .sibling_student_ids,
                                                        o.value,
                                                    ],
                                                );
                                                setSiblingQuery('');
                                            }}
                                        >
                                            {o.label}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>

                    <Section title="6. Pas foto">
                        <CameraCapture
                            key={editing?.id ?? 'new'}
                            label="Pas foto calon siswa (opsional)"
                            currentUrl={editing?.photo_url}
                            onChange={(file) => form.setData('photo', file)}
                        />
                        <InputError message={form.errors.photo} />
                    </Section>

                    {editing && editing.documents.length > 0 && (
                        <Section title="7. Berkas persyaratan dari formulir online">
                            <ul className="divide-y rounded-md border">
                                {editing.documents.map((d) => (
                                    <li
                                        key={d.id}
                                        className="flex items-center justify-between gap-3 px-3 py-2 text-sm"
                                    >
                                        <span className="min-w-0 truncate">
                                            {d.requirement && (
                                                <strong className="mr-2">
                                                    {d.requirement}
                                                </strong>
                                            )}
                                            {d.name}
                                        </span>
                                        <span className="flex shrink-0 items-center gap-3">
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {formatFileSize(d.size)}
                                            </span>
                                            <a
                                                href={d.url}
                                                target="_blank"
                                                rel="noopener"
                                                className="font-medium text-primary hover:underline"
                                            >
                                                Buka
                                            </a>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <fieldset className="grid gap-4 rounded-lg border border-border p-4">
            <legend className="px-1 text-sm font-semibold">{title}</legend>
            {children}
        </fieldset>
    );
}

function SimpleSelect({
    id,
    label,
    value,
    options,
    onChange,
    error,
}: {
    id: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (v: string) => void;
    error?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger id={id}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {options.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}

PpdbApplicants.layout = (page: ReactNode) => page;

function formatFileSize(bytes: number): string {
    return bytes >= 1048576
        ? `${formatNumber(bytes / 1048576, 1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
