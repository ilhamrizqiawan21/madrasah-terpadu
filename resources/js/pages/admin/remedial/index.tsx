import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Plus } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import ReportRemedialController from '@/actions/App/Http/Controllers/Admin/ReportRemedialController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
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
import { formatDate } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type ProgramRow = {
    id: number;
    classroom: string;
    subject: string;
    term: string;
    term_label: string;
    component: string;
    component_label: string;
    method: string;
    method_label: string;
    scheduled_on: string | null;
    status: string;
    status_label: string;
    total_participants: number;
    scored_count: number;
};

type Suggestion = {
    teaching_assignment_id: number;
    classroom: string;
    subject: string;
    term: string;
    component: string;
    assessment_scope_id: number | null;
    component_label: string;
    kktp: number;
    below_count: number;
};

type AssignmentOption = {
    id: number;
    label: string;
    scopes: { id: number; sequence: number; summary: string }[];
};

type MethodOption = {
    value: string;
    label: string;
    disabled: boolean;
};

type Props = {
    programs: ProgramRow[];
    suggestions: Suggestion[];
    assignments: AssignmentOption[];
    filters: {
        assignment_id: number | null;
        term: string;
        status: string;
    };
    methods: MethodOption[];
};

export default function RemedialIndex({
    programs,
    suggestions,
    assignments,
    filters,
    methods,
}: Props) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        teaching_assignment_id: assignments[0] ? String(assignments[0].id) : '',
        term: filters.term || 'mid',
        component: 'scope',
        assessment_scope_id: '',
        method: 'tes_tulis',
        scheduled_on: '',
        instructions: '',
    });

    const selectedAssignment = assignments.find(
        (a) => String(a.id) === form.data.teaching_assignment_id,
    );

    const visit = (changes: Partial<Props['filters']>): void => {
        router.get(
            ReportRemedialController.index.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...changes }).filter(
                    ([, v]) => v !== '' && v !== null,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openFromSuggestion = (s: Suggestion): void => {
        form.clearErrors();
        form.setData({
            teaching_assignment_id: String(s.teaching_assignment_id),
            term: s.term,
            component: s.component,
            assessment_scope_id: s.assessment_scope_id
                ? String(s.assessment_scope_id)
                : '',
            method: 'tes_tulis',
            scheduled_on: '',
            instructions: '',
        });
        setOpen(true);
    };

    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.post(ReportRemedialController.store.url(), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    const columns: DataTableColumn<ProgramRow>[] = [
        {
            key: 'subject',
            label: 'Mapel & Rombel',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.subject}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.classroom} · {r.term_label}
                    </div>
                </div>
            ),
        },
        {
            key: 'component',
            label: 'Komponen',
            render: (r) => (
                <div>
                    <div>{r.component_label}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.method_label}
                        {r.scheduled_on
                            ? ` · ${formatDate(r.scheduled_on)}`
                            : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'participants',
            label: 'Progres',
            align: 'center',
            className: 'tabular-nums',
            render: (r) => `${r.scored_count}/${r.total_participants}`,
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) => (
                <StatusBadge
                    variant={
                        r.status === 'selesai'
                            ? 'success'
                            : r.status === 'berjalan'
                              ? 'attention'
                              : 'muted'
                    }
                >
                    {r.status_label}
                </StatusBadge>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <Button asChild size="sm" variant="outline">
                    <Link href={ReportRemedialController.show.url(r.id)}>
                        Buka nilai
                    </Link>
                </Button>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                { title: 'Remedial', href: ReportRemedialController.index() },
            ]}
        >
            <Head title="Remedial Rapor" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Remedial"
                    description="Perbaikan nilai komponen di bawah KKTP tanpa menimpa nilai asli. Maksimal 2 percobaan per komponen."
                    actions={
                        <Button
                            type="button"
                            disabled={assignments.length === 0}
                            onClick={() => {
                                form.clearErrors();
                                setOpen(true);
                            }}
                        >
                            <Plus className="size-4" />
                            Buat remedial
                        </Button>
                    }
                />

                {suggestions.length > 0 ? (
                    <section
                        aria-label="Perlu remedial"
                        className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-4"
                    >
                        <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                            <AlertTriangle className="size-4 text-amber-600 dark:text-amber-400" />
                            Komponen perlu remedial ({suggestions.length})
                        </h2>
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {suggestions.map((s, idx) => (
                                <div
                                    key={idx}
                                    className="flex items-center justify-between gap-3 rounded-md border border-border bg-card p-3"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">
                                            {s.subject} · {s.classroom}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {s.component_label} (KKTP {s.kktp})
                                        </p>
                                        <p className="mt-0.5 text-xs font-semibold text-amber-700 tabular-nums dark:text-amber-400">
                                            {s.below_count} siswa di bawah KKTP
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => openFromSuggestion(s)}
                                    >
                                        Buat
                                    </Button>
                                </div>
                            ))}
                        </div>
                    </section>
                ) : null}

                <div className="flex flex-wrap items-center gap-2">
                    <FilterSelect
                        label="Jenis rapor"
                        all=""
                        value={filters.term}
                        options={[
                            { value: 'mid', label: 'STS (Tengah Semester)' },
                            {
                                value: 'final',
                                label: 'SAS/SAT (Akhir Semester)',
                            },
                        ]}
                        onChange={(v) => visit({ term: v || 'mid' })}
                    />
                    <FilterSelect
                        label="Penugasan"
                        all="Semua penugasan"
                        value={
                            filters.assignment_id
                                ? String(filters.assignment_id)
                                : ''
                        }
                        options={assignments.map((a) => ({
                            value: String(a.id),
                            label: a.label,
                        }))}
                        onChange={(v) =>
                            visit({ assignment_id: v ? Number(v) : null })
                        }
                    />
                    <FilterSelect
                        label="Status"
                        all="Semua status"
                        value={filters.status}
                        options={[
                            { value: 'berjalan', label: 'Berjalan' },
                            { value: 'selesai', label: 'Selesai' },
                        ]}
                        onChange={(v) => visit({ status: v })}
                    />
                </div>

                <DataTable
                    columns={columns}
                    data={programs}
                    rowKey={(r) => r.id}
                    empty={{
                        title: 'Belum ada program remedial',
                        description:
                            'Buat program remedial dari panel saran di atas atau tombol Buat remedial.',
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Buat program remedial"
                description="Peserta otomatis diambil dari siswa pada rombel ini yang nilainya masih di bawah KKTP komponen terpilih."
                onSubmit={submit}
                processing={form.processing}
                submitLabel="Buat program"
            >
                <div className="space-y-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="rem-assign">Penugasan</Label>
                        <Select
                            value={form.data.teaching_assignment_id}
                            onValueChange={(v) =>
                                form.setData({
                                    ...form.data,
                                    teaching_assignment_id: v,
                                    assessment_scope_id: '',
                                })
                            }
                        >
                            <SelectTrigger id="rem-assign">
                                <SelectValue placeholder="Pilih penugasan" />
                            </SelectTrigger>
                            <SelectContent>
                                {assignments.map((a) => (
                                    <SelectItem key={a.id} value={String(a.id)}>
                                        {a.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={form.errors.teaching_assignment_id}
                        />
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="rem-term">Jenis rapor</Label>
                            <Select
                                value={form.data.term}
                                onValueChange={(v) => form.setData('term', v)}
                            >
                                <SelectTrigger id="rem-term">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="mid">STS</SelectItem>
                                    <SelectItem value="final">
                                        SAS / SAT
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.term} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="rem-comp">Komponen</Label>
                            <Select
                                value={form.data.component}
                                onValueChange={(v) =>
                                    form.setData('component', v)
                                }
                            >
                                <SelectTrigger id="rem-comp">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="scope">
                                        Lingkup Materi (Sumatif)
                                    </SelectItem>
                                    <SelectItem value="mid_test">
                                        Tes STS
                                    </SelectItem>
                                    <SelectItem value="final_test">
                                        Tes SAS/SAT
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.component} />
                        </div>
                    </div>

                    {form.data.component === 'scope' ? (
                        <div className="grid gap-1.5">
                            <Label htmlFor="rem-scope">Lingkup materi</Label>
                            <Select
                                value={form.data.assessment_scope_id}
                                onValueChange={(v) =>
                                    form.setData('assessment_scope_id', v)
                                }
                            >
                                <SelectTrigger id="rem-scope">
                                    <SelectValue placeholder="Pilih LM" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(selectedAssignment?.scopes ?? []).map(
                                        (sc) => (
                                            <SelectItem
                                                key={sc.id}
                                                value={String(sc.id)}
                                            >
                                                LM {sc.sequence}: {sc.summary}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={form.errors.assessment_scope_id}
                            />
                        </div>
                    ) : null}

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="rem-method">Metode</Label>
                            <Select
                                value={form.data.method}
                                onValueChange={(v) => form.setData('method', v)}
                            >
                                <SelectTrigger id="rem-method">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {methods.map((m) => (
                                        <SelectItem
                                            key={m.value}
                                            value={m.value}
                                            disabled={m.disabled}
                                        >
                                            {m.label}
                                            {m.disabled ? ' (segera)' : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.method} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="rem-date">Jadwal (opsional)</Label>
                            <Input
                                id="rem-date"
                                type="date"
                                value={form.data.scheduled_on}
                                onChange={(e) =>
                                    form.setData('scheduled_on', e.target.value)
                                }
                            />
                            <InputError message={form.errors.scheduled_on} />
                        </div>
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="rem-ins">
                            Instruksi / materi (opsional)
                        </Label>
                        <Textarea
                            id="rem-ins"
                            value={form.data.instructions}
                            onChange={(e) =>
                                form.setData('instructions', e.target.value)
                            }
                            maxLength={1000}
                        />
                        <InputError
                            message={
                                (form.errors as Record<string, string>)
                                    .student_ids ?? form.errors.instructions
                            }
                        />
                    </div>
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

RemedialIndex.layout = (page: ReactNode) => page;
