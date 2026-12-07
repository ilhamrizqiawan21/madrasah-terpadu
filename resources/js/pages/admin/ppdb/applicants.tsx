import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Ban,
    CalendarClock,
    Check,
    ChevronDown,
    FileCheck2,
    KeyRound,
    Pencil,
    Printer,
    RefreshCw,
    RotateCcw,
    Trash2,
    Upload,
    UserPlus,
    X,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import type {
    CorrectionApplicant,
    CorrectionTarget,
} from '@/components/ppdb/applicant-correction-dialog';
import { ApplicantCorrectionDialog } from '@/components/ppdb/applicant-correction-dialog';
import type { StagedApplicantItem } from '@/components/ppdb/staged-applicant-dialog';
import { StagedApplicantDialog } from '@/components/ppdb/staged-applicant-dialog';
import { CameraCapture } from '@/components/app/camera-capture';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import { StudentSearch } from '@/components/app/student-search';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';
import { formatNumber } from '@/lib/format';

type Option = { value: string; label: string };

type Applicant = StagedApplicantItem &
    CorrectionApplicant & {
        unit_id: number;
        source: 'office' | 'online';
        nisn: string | null;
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
        status_label: string;
        stage: { label: string; tone: StatusBadgeVariant };
        expired: boolean;
        unit: string;
        photo_url: string | null;
        has_account: boolean;
        account_username: string | null;
        wave_slots: { key: number; label: string; required: boolean }[];
        pending_docs_count: number;
        documents: {
            id: number;
            requirement: string | null;
            name: string;
            size: number;
            status: 'pending' | 'accepted' | 'revision';
            status_label: string;
            review_note: string | null;
            url: string;
        }[];
        student_nis: string | null;
        whatsapp: string | null;
        guardian_display: string | null;
    };

type Props = {
    canManage?: boolean;
    applicants: PaginatedResource<Applicant>;
    filters: {
        unit_id: number | null;
        status: string;
        gender: string;
        search: string;
        needs_doc_review: boolean;
        expired: boolean;
    };
    units: Option[];
    waves: (Option & { unit_id: number; requirements: string | null })[];
    sessionsByWave?: Record<number, Option[]>;
    statuses: Option[];
    relations: Option[];
    siblingOptions: Option[];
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
    canManage = true,
    applicants,
    filters,
    units,
    waves,
    sessionsByWave = {},
    statuses,
    relations,
    siblingOptions,
}: Props) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Applicant | null>(null);
    const [docApplicantId, setDocApplicantId] = useState<number | null>(null);
    const [stagedApplicantId, setStagedApplicantId] = useState<number | null>(
        null,
    );
    const [correction, setCorrection] = useState<CorrectionTarget | null>(null);
    const [revisionDocId, setRevisionDocId] = useState<number | null>(null);
    const [revisionNote, setRevisionNote] = useState('');
    const [siblingQuery, setSiblingQuery] = useState('');
    const [accountModalDismissed, setAccountModalDismissed] = useState<
        string | null
    >(null);
    const form = useForm(blank(waves[0]?.value ?? ''));
    const docUploadForm = useForm<{
        requirement: string;
        document: File | null;
    }>({
        requirement: '',
        document: null,
    });

    const pageProps = usePage<{
        flash?: {
            created_account?: {
                name: string;
                registration_number: string;
                username: string;
                password: string;
            };
        };
    }>().props;
    const createdAccount = pageProps.flash?.created_account;
    const showCreatedAccount =
        createdAccount !== undefined &&
        createdAccount.username !== accountModalDismissed;

    const docApplicant =
        docApplicantId !== null
            ? (applicants.data.find((a) => a.id === docApplicantId) ?? null)
            : null;

    const openDocPanel = (a: Applicant): void => {
        setDocApplicantId(a.id);
        setRevisionDocId(null);
        setRevisionNote('');
        docUploadForm.reset();
        docUploadForm.setData('requirement', a.wave_slots[0]?.label ?? '');
    };

    const visit = (
        changes: Partial<
            Omit<Props['filters'], 'needs_doc_review'> & {
                needs_doc_review?: number | boolean | null;
                expired?: number | boolean | null;
            }
        >,
    ): void => {
        const query = { ...filters, ...changes };
        router.get(
            PpdbController.applicants.url(),
            Object.fromEntries(
                Object.entries(query).filter(
                    ([, v]) =>
                        v !== '' &&
                        v !== null &&
                        v !== undefined &&
                        v !== false,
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
                            className="hidden size-10 shrink-0 rounded-md object-cover @2xl:block"
                            loading="lazy"
                        />
                    ) : (
                        <div className="hidden size-10 shrink-0 rounded-md bg-muted @2xl:block" />
                    )}
                    <div>
                        <div className="font-medium">{a.name}</div>
                        <div className="text-xs text-muted-foreground tabular-nums">
                            {a.registration_number} · {a.wave}
                            {a.documents.length > 0
                                ? ` · ${a.documents.length} berkas`
                                : ''}
                        </div>
                        <div className="mt-1 @2xl:hidden">
                            <StatusBadge variant={a.stage.tone}>
                                {a.stage.label}
                            </StatusBadge>
                        </div>
                    </div>
                </div>
            ),
        },
        {
            key: 'guardian',
            label: 'Wali & WhatsApp',
            className: 'hidden @3xl:table-cell',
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
            label: 'Tahap',
            className: 'hidden @2xl:table-cell',
            render: (a) => (
                <div className="space-y-0.5">
                    <StatusBadge variant={a.stage.tone}>
                        {a.stage.label}
                    </StatusBadge>
                    {a.student_nis ? (
                        <div className="text-xs text-muted-foreground">
                            NIS {a.student_nis}
                        </div>
                    ) : null}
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
                    <div className="flex items-center justify-center gap-1">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={`Kelola ${a.name}`}
                                >
                                    Kelola
                                    <ChevronDown className="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-72">
                                <DropdownMenuItem onSelect={() => openEdit(a)}>
                                    <Pencil />
                                    Ubah data pendaftar
                                </DropdownMenuItem>
                                {a.flow === 'staged' ? (
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            setStagedApplicantId(a.id)
                                        }
                                    >
                                        <CalendarClock />
                                        Jadwal tes dan isian data
                                    </DropdownMenuItem>
                                ) : null}
                                <DropdownMenuItem
                                    onSelect={() => openDocPanel(a)}
                                >
                                    <FileCheck2 />
                                    Periksa berkas
                                </DropdownMenuItem>
                                {!a.has_account ? (
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            router.post(
                                                PpdbController.createAccount.url(
                                                    a.id,
                                                ),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <KeyRound />
                                        Buat akun pendaftar
                                    </DropdownMenuItem>
                                ) : null}
                                <DropdownMenuSeparator />
                                <CorrectionMenuItem
                                    icon={Ban}
                                    label="Batalkan tagihan daftar ulang"
                                    allowed={a.can_void_bill}
                                    blockedReason={a.void_bill_blocked_reason}
                                    onSelect={() =>
                                        setCorrection({
                                            kind: 'void_bill',
                                            applicant: a,
                                        })
                                    }
                                />
                                <CorrectionMenuItem
                                    icon={RefreshCw}
                                    label="Terbitkan ulang tagihan"
                                    allowed={a.can_reissue_bill}
                                    blockedReason={
                                        a.reissue_bill_blocked_reason
                                    }
                                    onSelect={() =>
                                        setCorrection({
                                            kind: 'reissue_bill',
                                            applicant: a,
                                        })
                                    }
                                />
                                <CorrectionMenuItem
                                    icon={RotateCcw}
                                    label="Kembalikan ke Belum dinilai"
                                    allowed={a.can_reset_decision}
                                    blockedReason={
                                        a.reset_decision_blocked_reason
                                    }
                                    onSelect={() =>
                                        setCorrection({
                                            kind: 'reset_decision',
                                            applicant: a,
                                        })
                                    }
                                />
                                <CorrectionMenuItem
                                    icon={Trash2}
                                    label="Hapus pendaftar"
                                    allowed={a.can_archive}
                                    blockedReason={a.archive_blocked_reason}
                                    onSelect={() =>
                                        setCorrection({
                                            kind: 'archive',
                                            applicant: a,
                                        })
                                    }
                                />
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Hapus pendaftar ${a.name}`}
                                    aria-disabled={!a.can_archive}
                                    className={
                                        a.can_archive
                                            ? 'text-destructive hover:text-destructive'
                                            : 'cursor-not-allowed text-muted-foreground opacity-55'
                                    }
                                    onClick={() => {
                                        if (a.can_archive) {
                                            setCorrection({
                                                kind: 'archive',
                                                applicant: a,
                                            });
                                        }
                                    }}
                                >
                                    <Trash2
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent className="max-w-xs">
                                {a.can_archive
                                    ? 'Hapus pendaftar (arsipkan)'
                                    : (a.archive_blocked_reason ??
                                      'Pendaftar tidak dapat dihapus.')}
                            </TooltipContent>
                        </Tooltip>
                    </div>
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
                    description="Semua calon siswa dan tahap pendaftarannya saat ini."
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
                                    {canManage && (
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
                                    )}
                                </>
                            }
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                    <StudentSearch
                        placeholder="Cari nama atau nomor"
                        value={filters.search}
                        className="col-span-2 w-full sm:max-w-xs"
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
                        label="Saring status formulir"
                        all="Semua status formulir"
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
                    <FilterSelect
                        label="Saring masa pendaftaran"
                        all="Semua pendaftaran"
                        value={filters.expired ? '1' : ''}
                        options={[{ value: '1', label: 'Kedaluwarsa' }]}
                        onChange={(v) => visit({ expired: v === '1' })}
                    />
                    <FilterSelect
                        label="Saring berkas"
                        all="Semua berkas"
                        value={filters.needs_doc_review ? '1' : ''}
                        options={[
                            { value: '1', label: 'Berkas perlu diperiksa' },
                        ]}
                        onChange={(v) =>
                            visit({ needs_doc_review: v === '1' ? 1 : null })
                        }
                    />
                </div>

                <DataTable
                    columns={columns.filter(
                        (col) => canManage || col.key !== 'actions',
                    )}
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

            <Dialog
                open={docApplicant !== null}
                onOpenChange={(isOpen) => {
                    if (!isOpen) {
                        setDocApplicantId(null);
                        setRevisionDocId(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-x-hidden overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            Verifikasi berkas · {docApplicant?.name}
                        </DialogTitle>
                        <DialogDescription>
                            {docApplicant?.registration_number} ·{' '}
                            {docApplicant?.wave}
                        </DialogDescription>
                    </DialogHeader>

                    {docApplicant ? (
                        <div className="min-w-0 space-y-4">
                            {docApplicant.documents.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada berkas yang diunggah.
                                </p>
                            ) : (
                                <ul className="min-w-0 divide-y rounded-md border">
                                    {docApplicant.documents.map((d) => (
                                        <li
                                            key={d.id}
                                            className="min-w-0 space-y-2 p-3 text-sm"
                                        >
                                            <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-medium break-words">
                                                        {d.requirement ??
                                                            d.name}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {d.name} ·{' '}
                                                        {formatFileSize(d.size)}
                                                    </p>
                                                    {d.review_note ? (
                                                        <p className="mt-1 text-xs text-destructive">
                                                            Catatan:{' '}
                                                            {d.review_note}
                                                        </p>
                                                    ) : null}
                                                </div>
                                                <div className="flex shrink-0 items-center gap-1.5">
                                                    <StatusBadge
                                                        variant={
                                                            d.status ===
                                                            'accepted'
                                                                ? 'success'
                                                                : d.status ===
                                                                    'revision'
                                                                  ? 'destructive'
                                                                  : 'attention'
                                                        }
                                                    >
                                                        {d.status_label}
                                                    </StatusBadge>
                                                    <a
                                                        href={d.url}
                                                        target="_blank"
                                                        rel="noopener"
                                                        className="text-xs font-medium text-primary hover:underline"
                                                    >
                                                        Buka
                                                    </a>
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2">
                                                {d.status !== 'accepted' ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            router.post(
                                                                PpdbController.reviewDocument.url(
                                                                    d.id,
                                                                ),
                                                                {
                                                                    status: 'accepted',
                                                                },
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <Check className="size-3.5" />
                                                        Terima
                                                    </Button>
                                                ) : null}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => {
                                                        setRevisionDocId(d.id);
                                                        setRevisionNote(
                                                            d.review_note ?? '',
                                                        );
                                                    }}
                                                >
                                                    <X className="size-3.5" />
                                                    Minta perbaikan
                                                </Button>
                                            </div>

                                            {revisionDocId === d.id ? (
                                                <div className="flex flex-col gap-2 pt-1 sm:flex-row sm:items-center">
                                                    <Input
                                                        className="min-w-0 flex-1"
                                                        placeholder="Tulis alasan perbaikan (wajib)"
                                                        value={revisionNote}
                                                        onChange={(e) =>
                                                            setRevisionNote(
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={
                                                            revisionNote.trim() ===
                                                            ''
                                                        }
                                                        onClick={() =>
                                                            router.post(
                                                                PpdbController.reviewDocument.url(
                                                                    d.id,
                                                                ),
                                                                {
                                                                    status: 'revision',
                                                                    review_note:
                                                                        revisionNote,
                                                                },
                                                                {
                                                                    preserveScroll: true,
                                                                    onSuccess:
                                                                        () => {
                                                                            setRevisionDocId(
                                                                                null,
                                                                            );
                                                                            setRevisionNote(
                                                                                '',
                                                                            );
                                                                        },
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Kirim
                                                    </Button>
                                                </div>
                                            ) : null}
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {docApplicant.wave_slots.length > 0 ? (
                                <form
                                    className="min-w-0 space-y-2 rounded-md border border-border p-3"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        docUploadForm.post(
                                            PpdbController.uploadApplicantDocument.url(
                                                docApplicant.id,
                                            ),
                                            {
                                                forceFormData: true,
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    docUploadForm.setData(
                                                        'document',
                                                        null,
                                                    ),
                                            },
                                        );
                                    }}
                                >
                                    <p className="text-xs font-semibold">
                                        Unggah berkas atas nama pendaftar
                                    </p>
                                    <div className="grid min-w-0 gap-2 sm:grid-cols-2">
                                        <Select
                                            value={
                                                docUploadForm.data.requirement
                                            }
                                            onValueChange={(v) =>
                                                docUploadForm.setData(
                                                    'requirement',
                                                    v,
                                                )
                                            }
                                        >
                                            <SelectTrigger className="w-full min-w-0">
                                                <SelectValue placeholder="Pilih slot syarat" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {docApplicant.wave_slots.map(
                                                    (slot) => (
                                                        <SelectItem
                                                            key={slot.key}
                                                            value={slot.label}
                                                        >
                                                            {slot.label}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <Input
                                            type="file"
                                            className="w-full min-w-0"
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            onChange={(e) =>
                                                docUploadForm.setData(
                                                    'document',
                                                    e.target.files?.[0] ?? null,
                                                )
                                            }
                                        />
                                    </div>
                                    <InputError
                                        message={docUploadForm.errors.document}
                                    />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={
                                            docUploadForm.processing ||
                                            !docUploadForm.data.requirement ||
                                            docUploadForm.data.document === null
                                        }
                                    >
                                        <Upload className="size-3.5" />
                                        Unggah berkas
                                    </Button>
                                </form>
                            ) : null}
                        </div>
                    ) : null}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDocApplicantId(null)}
                        >
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={showCreatedAccount}
                onOpenChange={(isOpen) => {
                    if (!isOpen && createdAccount) {
                        setAccountModalDismissed(createdAccount.username);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Akun portal pendaftar dibuat</DialogTitle>
                        <DialogDescription>
                            Catat dan serahkan informasi login berikut kepada{' '}
                            {createdAccount?.name}. Sandi hanya ditampilkan
                            sekali.
                        </DialogDescription>
                    </DialogHeader>
                    {createdAccount ? (
                        <div className="space-y-2 rounded-md border border-border bg-muted/40 p-3 text-sm">
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Username
                                </span>
                                <span className="font-mono font-semibold">
                                    {createdAccount.username}
                                </span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Sandi awal
                                </span>
                                <span className="font-mono font-semibold">
                                    {createdAccount.password}
                                </span>
                            </div>
                        </div>
                    ) : null}
                    <DialogFooter>
                        <Button
                            type="button"
                            onClick={() => {
                                if (createdAccount) {
                                    setAccountModalDismissed(
                                        createdAccount.username,
                                    );
                                }
                            }}
                        >
                            Selesai
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <StagedApplicantDialog
                applicant={
                    stagedApplicantId !== null
                        ? (applicants.data.find(
                              (x) => x.id === stagedApplicantId,
                          ) ?? null)
                        : null
                }
                sessions={
                    stagedApplicantId !== null
                        ? (sessionsByWave[
                              applicants.data.find(
                                  (x) => x.id === stagedApplicantId,
                              )?.ppdb_wave_id ?? 0
                          ] ?? [])
                        : []
                }
                onClose={() => setStagedApplicantId(null)}
            />
            <ApplicantCorrectionDialog
                target={correction}
                onClose={() => setCorrection(null)}
            />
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

function CorrectionMenuItem({
    icon: Icon,
    label,
    allowed,
    blockedReason,
    onSelect,
}: {
    icon: typeof Ban;
    label: string;
    allowed: boolean;
    blockedReason: string | null;
    onSelect: () => void;
}) {
    return (
        <DropdownMenuItem
            aria-disabled={!allowed}
            className={
                allowed
                    ? 'items-start'
                    : 'cursor-not-allowed items-start opacity-70 focus:bg-muted/60'
            }
            onSelect={(event) => {
                if (!allowed) {
                    event.preventDefault();
                    return;
                }
                onSelect();
            }}
        >
            <Icon className="mt-0.5 size-4 shrink-0" />
            <div className="min-w-0 flex-1">
                <div className="font-medium">{label}</div>
                {!allowed && blockedReason ? (
                    <p className="mt-0.5 text-xs leading-snug whitespace-normal text-muted-foreground">
                        {blockedReason}
                    </p>
                ) : null}
            </div>
        </DropdownMenuItem>
    );
}

function formatFileSize(bytes: number): string {
    return bytes >= 1048576
        ? `${formatNumber(bytes / 1048576, 1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
