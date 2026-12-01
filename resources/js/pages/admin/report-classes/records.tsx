import { Head, router, useForm } from '@inertiajs/react';
import { ClipboardCheck, MessageSquareText, Save, Upload } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect, useMemo, useState } from 'react';
import ReportClassController from '@/actions/App/Http/Controllers/Admin/ReportClassController';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import type {
    ClassroomOption,
    Term,
    TermOption,
} from '@/components/report/report-shared';
import {
    ClassroomPicker,
    ExcelImportDialog,
    TermTabs,
} from '@/components/report/report-shared';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import { formatDate } from '@/lib/format';
import { dashboard } from '@/routes/admin';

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
    classrooms: ClassroomOption[];
    classroom: ClassroomOption | null;
    term: Term;
    terms: TermOption[];
    rows: Row[];
    range: { from: string; to: string } | null;
    locked: boolean;
};

type Draft = Record<number, Counts & { note: string }>;

const COUNT_FIELDS: { key: keyof Counts; label: string }[] = [
    { key: 'sick', label: 'Sakit' },
    { key: 'permit', label: 'Izin' },
    { key: 'absent', label: 'Alpa' },
];

const NOTE_MAX = 500;

function draftFrom(rows: Row[]): Draft {
    return Object.fromEntries(
        rows.map((r) => [
            r.student_id,
            { sick: r.sick, permit: r.permit, absent: r.absent, note: r.note },
        ]),
    );
}

/**
 * Kehadiran & Catatan Wali Kelas (rapor-sts layar 13): S/I/A terisi dari presensi harian,
 * catatan per siswa, dan "Isi catatan massal" untuk siswa yang catatannya masih kosong.
 */
export default function ReportClassRecords({
    classrooms,
    classroom,
    term,
    terms,
    rows,
    range,
    locked,
}: Props) {
    const editable = classroom !== null && !locked;
    const [draft, setDraft] = useState<Draft>(() => draftFrom(rows));
    const [saving, setSaving] = useState(false);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [importOpen, setImportOpen] = useState(false);
    const bulk = useForm({ term, note: '' });

    useEffect(() => setDraft(draftFrom(rows)), [rows]);

    const unsaved = useMemo(() => rows.filter((r) => !r.saved).length, [rows]);
    const emptyNotes = rows.filter((r) => r.note.trim() === '').length;

    const visit = (query: { classroom_id?: number; term?: Term }): void =>
        router.get(
            ReportClassController.records.url(),
            { classroom_id: classroom?.id, term, ...query },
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
        if (classroom === null) {
            return;
        }

        router.put(
            ReportClassController.updateRecords.url(classroom.id),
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

    const submitBulk = (event: FormEvent): void => {
        event.preventDefault();

        if (classroom === null) {
            return;
        }

        bulk.transform((data) => ({ ...data, term }));
        bulk.post(ReportClassController.batchNote.url(classroom.id), {
            preserveScroll: true,
            onSuccess: () => {
                setBulkOpen(false);
                bulk.reset('note');
            },
        });
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Kehadiran & Catatan',
                    href: ReportClassController.records.url(),
                },
            ]}
        >
            <Head title="Kehadiran & Catatan" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Kehadiran & Catatan Wali Kelas"
                    description={
                        classroom
                            ? `${classroom.name} · ${rows.length} siswa${range ? ` · presensi ${formatDate(range.from)} s.d. ${formatDate(range.to)}` : ''}`
                            : undefined
                    }
                    actions={
                        editable &&
                        rows.length > 0 && (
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
                                    variant="outline"
                                    onClick={() => setImportOpen(true)}
                                >
                                    <Upload
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Upload Excel
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => setBulkOpen(true)}
                                >
                                    <MessageSquareText
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Isi catatan massal
                                </Button>
                                <Button onClick={save} disabled={saving}>
                                    <Save
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Simpan
                                </Button>
                            </div>
                        )
                    }
                />

                {classrooms.length === 0 ? (
                    <EmptyState
                        title="Anda belum menjadi wali kelas"
                        description="Menu ini untuk wali kelas. Wali kelas diatur operator di menu Kelas & Wali Kelas."
                    />
                ) : (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            {classrooms.length > 1 && (
                                <ClassroomPicker
                                    classrooms={classrooms}
                                    classroomId={classroom?.id ?? null}
                                    onChange={(id) =>
                                        visit({ classroom_id: id })
                                    }
                                />
                            )}
                            <TermTabs
                                terms={terms}
                                term={term}
                                onChange={(t) => visit({ term: t })}
                            />
                            {locked && (
                                <StatusBadge variant="attention">
                                    Nilai kelas dikunci: buka kunci di Status
                                    Nilai untuk mengubah
                                </StatusBadge>
                            )}
                        </div>

                        <p className="rounded-lg border border-primary/20 bg-primary/5 px-4 py-3 text-sm">
                            Catatan massal mengisi catatan yang sama untuk siswa
                            yang masih kosong. Catatan yang sudah diketik per
                            siswa tidak ditimpa.
                            {unsaved > 0 &&
                                ` ${unsaved} siswa belum disimpan; angka S/I/A diambil dari presensi harian.`}
                        </p>

                        {rows.length === 0 ? (
                            <EmptyState
                                title="Belum ada siswa aktif"
                                description="Siswa muncul setelah dimasukkan ke kelas ini."
                            />
                        ) : (
                            <div className="overflow-x-auto rounded-xl border bg-card">
                                <table className="w-full min-w-max border-collapse text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="w-10 px-2 py-2">
                                                No
                                            </th>
                                            <th className="px-3 py-2">NISN</th>
                                            <th className="min-w-48 px-3 py-2">
                                                Nama
                                            </th>
                                            {COUNT_FIELDS.map((f) => (
                                                <th
                                                    key={f.key}
                                                    className="px-2 py-2"
                                                >
                                                    {f.label}
                                                </th>
                                            ))}
                                            <th className="min-w-96 px-3 py-2">
                                                Catatan Wali Kelas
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
                                                <td className="px-3 py-2 tabular-nums">
                                                    {r.nisn ?? r.nis}
                                                </td>
                                                <th
                                                    scope="row"
                                                    className="px-3 py-2 text-left font-medium"
                                                >
                                                    {r.name}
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
                                                                    r.student_id
                                                                ]?.[f.key] ?? 0
                                                            }
                                                            disabled={!editable}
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
                                                        maxLength={NOTE_MAX}
                                                        aria-label={`Catatan ${r.name}`}
                                                        value={
                                                            draft[r.student_id]
                                                                ?.note ?? ''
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
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </>
                )}
            </div>

            {classroom !== null && (
                <ExcelImportDialog
                    open={importOpen}
                    onOpenChange={setImportOpen}
                    title="Upload kehadiran & catatan"
                    description="Kolom Sakit, Izin, Alpa (hari) dan Catatan Wali Kelas per siswa."
                    templateUrl={ReportClassController.recordsTemplate.url(
                        classroom.id,
                        { query: { term } },
                    )}
                    uploadUrl={ReportClassController.recordsImport.url(
                        classroom.id,
                    )}
                    term={term}
                />
            )}

            <FormDialog
                open={bulkOpen}
                onOpenChange={setBulkOpen}
                title="Isi catatan massal"
                description={`Catatan ini diisikan ke ${emptyNotes} siswa yang catatannya masih kosong (catatan yang belum disimpan di tabel tidak ikut).`}
                onSubmit={submitBulk}
                processing={bulk.processing}
                submitLabel="Isi catatan"
            >
                <div className="space-y-2">
                    <Label htmlFor="bulk-note">Catatan wali kelas</Label>
                    <Textarea
                        id="bulk-note"
                        rows={4}
                        maxLength={NOTE_MAX}
                        value={bulk.data.note}
                        onChange={(e) => bulk.setData('note', e.target.value)}
                    />
                    <InputError message={bulk.errors.note} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

ReportClassRecords.layout = (page: ReactNode) => page;
