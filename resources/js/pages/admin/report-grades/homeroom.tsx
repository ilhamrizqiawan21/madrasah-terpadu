import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ClipboardCheck,
    FileSpreadsheet,
    Lock,
    LockOpen,
    Printer,
    Save,
    Send,
    Settings2,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect, useMemo, useState } from 'react';
import ReportClassController from '@/actions/App/Http/Controllers/Admin/ReportClassController';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DateInput } from '@/components/app/date-input';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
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
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes/admin';

type Term = 'mid' | 'final';

type Counts = { sick: number; permit: number; absent: number };

type Row = Counts & {
    student_id: number;
    nis: string;
    nisn: string | null;
    name: string;
    note: string;
    saved: boolean;
    from_attendance: Counts;
};

type Props = {
    classrooms: { id: number; name: string }[];
    classroomId: number | null;
    term: Term;
    terms: { value: Term; label: string; code: string }[];
    subjects: {
        id: number;
        subject: string;
        teacher: string;
        submitted: boolean;
    }[];
    rows: Row[];
    range: { from: string; to: string } | null;
    lock: { locked_at: string; by: string } | null;
    printSettings: PrintSettings | null;
    can: { edit: boolean; unlock: boolean; settings: boolean };
};

type PrintSettings = {
    title: string;
    place: string;
    printed_on: string;
    paper: string;
    show_parent_response: boolean;
};

type Draft = Record<number, Counts & { note: string }>;

const COUNT_FIELDS: { key: keyof Counts; label: string }[] = [
    { key: 'sick', label: 'Sakit' },
    { key: 'permit', label: 'Izin' },
    { key: 'absent', label: 'Alpa' },
];

function draftFrom(rows: Row[]): Draft {
    return Object.fromEntries(
        rows.map((r) => [
            r.student_id,
            { sick: r.sick, permit: r.permit, absent: r.absent, note: r.note },
        ]),
    );
}

export default function ReportClassHomeroom({
    classrooms,
    classroomId,
    term,
    terms,
    subjects,
    rows,
    range,
    lock,
    printSettings,
    can,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const editable = can.edit && lock === null;
    const [draft, setDraft] = useState<Draft>(() => draftFrom(rows));
    const [saving, setSaving] = useState(false);
    const [confirm, setConfirm] = useState<'lock' | 'unlock' | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => setDraft(draftFrom(rows)), [rows]);

    const pending = subjects.filter((s) => !s.submitted);
    const [settingsOpen, setSettingsOpen] = useState(false);
    const [publishOpen, setPublishOpen] = useState(false);
    const settingsForm = useForm({
        term,
        title: printSettings?.title ?? '',
        place: printSettings?.place ?? '',
        printed_on: printSettings?.printed_on ?? '',
        paper: printSettings?.paper ?? 'a4',
        show_parent_response: printSettings?.show_parent_response ?? true,
    });

    const printUrl = (studentId?: number): string =>
        classroomId === null
            ? '#'
            : ReportClassController.print.url(classroomId, {
                  query: { term, student_id: studentId },
              });

    const openSettings = (): void => {
        settingsForm.clearErrors();
        settingsForm.setData({
            term,
            title: printSettings?.title ?? '',
            place: printSettings?.place ?? '',
            printed_on: printSettings?.printed_on ?? '',
            paper: printSettings?.paper ?? 'a4',
            show_parent_response: printSettings?.show_parent_response ?? true,
        });
        setSettingsOpen(true);
    };

    const submitSettings = (event: FormEvent): void => {
        event.preventDefault();

        if (classroomId === null) {
            return;
        }

        settingsForm.put(
            ReportClassController.updateSettings.url(classroomId),
            { preserveScroll: true, onSuccess: () => setSettingsOpen(false) },
        );
    };

    const publish = (): void => {
        if (classroomId === null) {
            return;
        }

        router.post(
            ReportClassController.publish.url(classroomId),
            { term },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => setPublishOpen(false),
            },
        );
    };
    const unsaved = useMemo(() => rows.filter((r) => !r.saved).length, [rows]);

    const visit = (query: { classroom_id?: number; term?: Term }): void =>
        router.get(
            ReportClassController.index.url(),
            { classroom_id: classroomId ?? undefined, term, ...query },
            { preserveScroll: true, replace: true },
        );

    const setField = (
        studentId: number,
        patch: Partial<Counts & { note: string }>,
    ): void =>
        setDraft((prev) => ({
            ...prev,
            [studentId]: { ...prev[studentId], ...patch },
        }));

    const fillFromAttendance = (): void =>
        setDraft((prev) =>
            Object.fromEntries(
                rows.map((r) => [
                    r.student_id,
                    { ...prev[r.student_id], ...r.from_attendance },
                ]),
            ),
        );

    const save = (): void => {
        if (classroomId === null) {
            return;
        }

        router.put(
            ReportClassController.updateRecords.url(classroomId),
            {
                term,
                entries: Object.entries(draft).map(([id, d]) => ({
                    student_id: Number(id),
                    ...d,
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    };

    const toggleLock = (): void => {
        if (classroomId === null || confirm === null) {
            return;
        }

        const options = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setConfirm(null),
        };

        if (confirm === 'lock') {
            router.post(
                ReportClassController.lock.url(classroomId),
                { term },
                options,
            );
        } else {
            router.delete(ReportClassController.unlock.url(classroomId), {
                ...options,
                data: { term },
            });
        }
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Rapor Kelas',
                    href: ReportClassController.index.url(),
                },
            ]}
        >
            <Head title="Rapor Kelas" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Rapor Kelas"
                    description="Pantau kiriman nilai tiap mapel, isi ketidakhadiran dan catatan wali kelas, lalu kunci rapor rombel."
                    actions={
                        classroomId !== null && (
                            <div className="flex flex-wrap gap-2">
                                {can.settings && (
                                    <Button
                                        variant="outline"
                                        onClick={openSettings}
                                    >
                                        <Settings2
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Pengaturan cetak
                                    </Button>
                                )}
                                {rows.length > 0 && (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button variant="outline">
                                                <FileSpreadsheet
                                                    className="size-4"
                                                    strokeWidth={1.75}
                                                />
                                                Leger
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            {(['pdf', 'excel'] as const).map(
                                                (format) => (
                                                    <DropdownMenuItem
                                                        key={format}
                                                        asChild
                                                    >
                                                        <a
                                                            href={ReportClassController.ledger.url(
                                                                classroomId,
                                                                {
                                                                    query: {
                                                                        term,
                                                                        format,
                                                                    },
                                                                },
                                                            )}
                                                            target={
                                                                format === 'pdf'
                                                                    ? '_blank'
                                                                    : undefined
                                                            }
                                                            rel="noreferrer"
                                                        >
                                                            Leger{' '}
                                                            {format === 'pdf'
                                                                ? 'PDF'
                                                                : 'Excel'}
                                                        </a>
                                                    </DropdownMenuItem>
                                                ),
                                            )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                )}
                                {rows.length > 0 && (
                                    <Button asChild variant="soft">
                                        <a
                                            href={printUrl()}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <Printer
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Cetak semua
                                        </a>
                                    </Button>
                                )}
                                {lock !== null &&
                                    can.edit &&
                                    term === 'mid' && (
                                        <Button
                                            onClick={() => setPublishOpen(true)}
                                        >
                                            <Send
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Terbitkan ke wali
                                        </Button>
                                    )}
                                {lock === null && can.edit && (
                                    <Button onClick={() => setConfirm('lock')}>
                                        <Lock
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Kunci rapor {current.code}
                                    </Button>
                                )}
                                {lock !== null && can.unlock && (
                                    <Button
                                        variant="outline"
                                        onClick={() => setConfirm('unlock')}
                                    >
                                        <LockOpen
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Buka kunci
                                    </Button>
                                )}
                            </div>
                        )
                    }
                />

                {classrooms.length === 0 ? (
                    <EmptyState
                        title="Belum ada rombel perwalian"
                        description="Halaman ini tersedia untuk wali kelas. Wali kelas diatur admin di menu Kelas & Wali Kelas."
                    />
                ) : (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="space-y-2">
                                <Label htmlFor="rc-classroom">Rombel</Label>
                                <Select
                                    value={String(classroomId ?? '')}
                                    onValueChange={(v) =>
                                        visit({ classroom_id: Number(v) })
                                    }
                                >
                                    <SelectTrigger
                                        id="rc-classroom"
                                        className="w-48"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {classrooms.map((c) => (
                                            <SelectItem
                                                key={c.id}
                                                value={String(c.id)}
                                            >
                                                {c.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div
                                role="tablist"
                                aria-label="Jenis rapor"
                                className="inline-flex rounded-lg border bg-card p-1"
                            >
                                {terms.map((t) => (
                                    <button
                                        key={t.value}
                                        type="button"
                                        role="tab"
                                        aria-selected={t.value === term}
                                        onClick={() => visit({ term: t.value })}
                                        className={cn(
                                            'rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                            t.value === term
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {t.label} ({t.code})
                                    </button>
                                ))}
                            </div>
                            {lock !== null && (
                                <StatusBadge variant="attention">
                                    Dikunci {lock.by} ·{' '}
                                    {formatDateTime(lock.locked_at)}
                                </StatusBadge>
                            )}
                        </div>

                        <section className="space-y-3 rounded-xl border bg-card p-4">
                            <h2 className="text-base font-semibold">
                                Kiriman nilai mapel
                                <span className="ml-2 text-sm font-normal text-muted-foreground tabular-nums">
                                    {subjects.length - pending.length}/
                                    {subjects.length} terkirim
                                </span>
                            </h2>
                            {subjects.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Rombel ini belum punya penugasan mengajar.
                                </p>
                            ) : (
                                <ul className="grid gap-2 @2xl:grid-cols-2">
                                    {subjects.map((s) => (
                                        <li
                                            key={s.id}
                                            className="flex items-center justify-between gap-3 rounded-lg border px-3 py-2"
                                        >
                                            <Link
                                                href={ReportGradeController.show.url(
                                                    s.id,
                                                    { query: { term } },
                                                )}
                                                className="min-w-0 text-sm hover:underline"
                                            >
                                                <span className="block truncate font-medium">
                                                    {s.subject}
                                                </span>
                                                <span className="block truncate text-xs text-muted-foreground">
                                                    {s.teacher}
                                                </span>
                                            </Link>
                                            {s.submitted ? (
                                                <StatusBadge variant="success">
                                                    Terkirim
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge variant="muted">
                                                    Belum dikirim
                                                </StatusBadge>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-base font-semibold">
                                        Ketidakhadiran & catatan wali kelas
                                    </h2>
                                    {range && (
                                        <p className="text-xs text-muted-foreground">
                                            Presensi harian{' '}
                                            {formatDate(range.from)} –{' '}
                                            {formatDate(range.to)}
                                            {unsaved > 0 &&
                                                ` · ${unsaved} siswa belum disimpan (angka diambil dari presensi)`}
                                        </p>
                                    )}
                                </div>
                                {editable && rows.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            variant="outline"
                                            onClick={fillFromAttendance}
                                        >
                                            <ClipboardCheck
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Isi dari presensi
                                        </Button>
                                        <Button
                                            onClick={save}
                                            disabled={saving}
                                        >
                                            <Save
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Simpan
                                        </Button>
                                    </div>
                                )}
                            </div>

                            {rows.length === 0 ? (
                                <EmptyState
                                    title="Belum ada siswa aktif"
                                    description="Siswa muncul setelah dimasukkan ke rombel ini."
                                />
                            ) : (
                                <div className="overflow-x-auto rounded-xl border bg-card">
                                    <table className="w-full min-w-max border-collapse text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                <th className="w-10 px-2 py-2">
                                                    No
                                                </th>
                                                <th className="min-w-48 px-3 py-2">
                                                    Nama siswa
                                                </th>
                                                {COUNT_FIELDS.map((f) => (
                                                    <th
                                                        key={f.key}
                                                        className="px-2 py-2"
                                                    >
                                                        {f.label}
                                                    </th>
                                                ))}
                                                <th className="min-w-80 px-3 py-2">
                                                    Catatan wali kelas
                                                </th>
                                                <th className="w-16 px-2 py-2">
                                                    Rapor
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {rows.map((r, i) => (
                                                <tr
                                                    key={r.student_id}
                                                    className="border-b align-top last:border-b-0"
                                                >
                                                    <td className="px-2 py-2 text-center tabular-nums">
                                                        {i + 1}
                                                    </td>
                                                    <th
                                                        scope="row"
                                                        className="px-3 py-2 text-left font-medium"
                                                    >
                                                        {r.name}
                                                        <span className="block text-xs font-normal text-muted-foreground tabular-nums">
                                                            NISN {r.nisn ?? '—'}
                                                        </span>
                                                    </th>
                                                    {COUNT_FIELDS.map((f) => (
                                                        <td
                                                            key={f.key}
                                                            className="px-1 py-2"
                                                        >
                                                            <Input
                                                                type="number"
                                                                min={0}
                                                                aria-label={`${f.label} ${r.name}`}
                                                                className="h-8 w-16 text-center tabular-nums"
                                                                value={
                                                                    draft[
                                                                        r
                                                                            .student_id
                                                                    ]?.[
                                                                        f.key
                                                                    ] ?? 0
                                                                }
                                                                disabled={
                                                                    !editable
                                                                }
                                                                onChange={(e) =>
                                                                    setField(
                                                                        r.student_id,
                                                                        {
                                                                            [f.key]:
                                                                                Number(
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                                ),
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                    ))}
                                                    <td className="px-3 py-2">
                                                        <Textarea
                                                            rows={2}
                                                            maxLength={1000}
                                                            aria-label={`Catatan ${r.name}`}
                                                            value={
                                                                draft[
                                                                    r.student_id
                                                                ]?.note ?? ''
                                                            }
                                                            disabled={!editable}
                                                            onChange={(e) =>
                                                                setField(
                                                                    r.student_id,
                                                                    {
                                                                        note: e
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2 text-center">
                                                        <Tooltip>
                                                            <TooltipTrigger
                                                                asChild
                                                            >
                                                                <Button
                                                                    asChild
                                                                    size="icon"
                                                                    variant="ghost"
                                                                >
                                                                    <a
                                                                        href={printUrl(
                                                                            r.student_id,
                                                                        )}
                                                                        target="_blank"
                                                                        rel="noreferrer"
                                                                        aria-label={`Cetak rapor ${r.name}`}
                                                                    >
                                                                        <Printer className="size-4" />
                                                                    </a>
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                Cetak rapor
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>
                    </>
                )}
            </div>

            <ConfirmDialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={
                    confirm === 'lock'
                        ? `Kunci rapor ${current.code}?`
                        : `Buka kunci rapor ${current.code}?`
                }
                description={
                    confirm === 'lock'
                        ? pending.length > 0
                            ? `Masih ada ${pending.length} mapel yang belum mengirim nilai.`
                            : 'Setelah dikunci, nilai dan catatan tidak bisa diubah dan rapor siap dicetak.'
                        : 'Wali kelas dan guru bisa mengubah lagi setelah kiriman nilai dibuka.'
                }
                confirmLabel={confirm === 'lock' ? 'Kunci' : 'Buka kunci'}
                loading={busy}
                onConfirm={toggleLock}
            />
            <ConfirmDialog
                open={publishOpen}
                onOpenChange={setPublishOpen}
                title="Terbitkan rapor STS ke wali?"
                description="PDF rapor tiap siswa disimpan di E-Rapor dan bisa diunduh wali di portal. Rapor yang sudah terbit akan diganti."
                confirmLabel="Terbitkan"
                loading={busy}
                onConfirm={publish}
            />

            <FormDialog
                open={settingsOpen}
                onOpenChange={setSettingsOpen}
                title={`Pengaturan cetak rapor ${current.code}`}
                description="Berlaku untuk semua rombel di unit ini pada semester ini."
                onSubmit={submitSettings}
                processing={settingsForm.processing}
            >
                <div className="space-y-2">
                    <Label htmlFor="ps-title">Judul rapor</Label>
                    <Input
                        id="ps-title"
                        value={settingsForm.data.title}
                        onChange={(e) =>
                            settingsForm.setData('title', e.target.value)
                        }
                    />
                    <InputError message={settingsForm.errors.title} />
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="space-y-2">
                        <Label htmlFor="ps-place">Tempat</Label>
                        <Input
                            id="ps-place"
                            value={settingsForm.data.place}
                            onChange={(e) =>
                                settingsForm.setData('place', e.target.value)
                            }
                        />
                        <InputError message={settingsForm.errors.place} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="ps-date">Tanggal rapor</Label>
                        <DateInput
                            id="ps-date"
                            value={settingsForm.data.printed_on}
                            onChange={(e) =>
                                settingsForm.setData(
                                    'printed_on',
                                    e.target.value,
                                )
                            }
                        />
                        <InputError message={settingsForm.errors.printed_on} />
                    </div>
                </div>
                <div className="space-y-2">
                    <Label htmlFor="ps-paper">Ukuran kertas</Label>
                    <Select
                        value={settingsForm.data.paper}
                        onValueChange={(v) => settingsForm.setData('paper', v)}
                    >
                        <SelectTrigger id="ps-paper">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="a4">
                                A4 (210 × 297 mm)
                            </SelectItem>
                            <SelectItem value="f4">
                                F4 (215 × 330 mm)
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="ps-parent"
                        checked={settingsForm.data.show_parent_response}
                        onCheckedChange={(checked) =>
                            settingsForm.setData(
                                'show_parent_response',
                                checked === true,
                            )
                        }
                    />
                    <Label htmlFor="ps-parent">
                        Tampilkan kotak tanggapan orang tua/wali
                    </Label>
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

ReportClassHomeroom.layout = (page: ReactNode) => page;
