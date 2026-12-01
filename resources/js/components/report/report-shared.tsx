import { Link, router, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';

/** Komponen dan tipe bersama halaman E-Rapor (alur rapor-sts, ADR-043). */

export type Term = 'mid' | 'final';
export type TermOption = { value: Term; label: string; code: string };
export type Interval = {
    value: string;
    label: string;
    min: number;
    max: number;
};

/** Tampilan nilai: desimal koma, "–" bila kosong (rapor-sts NFR-05). */
export function displayScore(value: string | number | null): string {
    if (value === null || value === '') {
        return '–';
    }

    // Rerata leger sudah diformat backend dengan koma desimal (mis. "80,5").
    if (typeof value === 'string' && value.includes(',')) {
        return value;
    }

    const n = Number(value);

    return Number.isInteger(n)
        ? String(n)
        : n.toFixed(2).replace(/0$/, '').replace('.', ',');
}

/** Pembulatan half-up seperti GradeCalculator::round. */
export function roundScore(value: string): number | null {
    const trimmed = value.trim().replace(',', '.');

    if (trimmed === '' || Number.isNaN(Number(trimmed))) {
        return null;
    }

    return Math.floor(Number(trimmed) + 0.5);
}

/** Interval predikat dari KKTP, sama dengan AchievementResolver::intervals. */
export function intervalsFor(kktp: number): Interval[] {
    const band = 100 - kktp;
    const good = kktp + Math.floor((band + 2) / 3);
    const veryGood = kktp + Math.floor((2 * band + 2) / 3);

    return [
        {
            value: 'not_achieved',
            label: 'Belum Tercapai',
            min: 0,
            max: Math.max(0, kktp - 1),
        },
        { value: 'fair', label: 'Cukup', min: kktp, max: good - 1 },
        { value: 'good', label: 'Baik', min: good, max: veryGood - 1 },
        { value: 'very_good', label: 'Sangat Baik', min: veryGood, max: 100 },
    ];
}

export function achievementOf(value: string, kktp: number): Interval | null {
    const score = roundScore(value);

    if (score === null) {
        return null;
    }

    return (
        intervalsFor(kktp).find((i) => score >= i.min && score <= i.max) ?? null
    );
}

export const achievementVariant: Record<
    string,
    'success' | 'default' | 'warning' | 'destructive'
> = {
    very_good: 'success',
    good: 'default',
    fair: 'warning',
    not_achieved: 'destructive',
};

/** Legenda interval ketercapaian, seperti kotak "Interval" di modal RDM. */
export function IntervalLegend({ kktp }: { kktp: number }) {
    return (
        <dl className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            {intervalsFor(kktp).map((i) => (
                <div key={i.value} className="flex gap-1">
                    <dt>{i.label}:</dt>
                    <dd className="tabular-nums">
                        {i.min === 0 ? `< ${kktp}` : `${i.min}–${i.max}`}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

export function TermTabs({
    terms,
    term,
    onChange,
}: {
    terms: TermOption[];
    term: Term;
    onChange: (term: Term) => void;
}) {
    return (
        <div
            role="tablist"
            aria-label="Jenis rapor"
            className="flex max-w-full flex-wrap gap-0.5 rounded-lg border bg-card p-1"
        >
            {terms.map((t) => (
                <button
                    key={t.value}
                    type="button"
                    role="tab"
                    aria-selected={t.value === term}
                    aria-label={`${t.label} (${t.code})`}
                    title={`${t.label} (${t.code})`}
                    onClick={() => onChange(t.value)}
                    className={cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        t.value === term
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {/* Layar sempit: cukup kode (STS/SAS/SAT) agar baris tidak melebar. */}
                    <span className="hidden @4xl:inline">{t.label} (</span>
                    {t.code}
                    <span className="hidden @4xl:inline">)</span>
                </button>
            ))}
        </div>
    );
}

export type ClassroomOption = {
    id: number;
    name: string;
    grade: string;
    homeroom?: string | null;
};

/** Pemilih Tingkat → Kelas (rapor-sts layar 06/07). */
export function ClassroomPicker({
    classrooms,
    classroomId,
    onChange,
}: {
    classrooms: ClassroomOption[];
    classroomId: number | null;
    onChange: (id: number) => void;
}) {
    const grades = [...new Set(classrooms.map((c) => c.grade))];
    const current = classrooms.find((c) => c.id === classroomId) ?? null;
    const grade = current?.grade ?? grades[0] ?? '';
    const inGrade = classrooms.filter((c) => c.grade === grade);

    return (
        <div className="flex flex-wrap items-end gap-3">
            {grades.length > 1 && (
                <div className="space-y-2">
                    <Label htmlFor="rp-grade">Tingkat</Label>
                    <Select
                        value={grade}
                        onValueChange={(g) => {
                            const first = classrooms.find((c) => c.grade === g);

                            if (first) {
                                onChange(first.id);
                            }
                        }}
                    >
                        <SelectTrigger id="rp-grade" className="w-28">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {grades.map((g) => (
                                <SelectItem key={g} value={g}>
                                    {g}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}
            <div className="space-y-2">
                <Label htmlFor="rp-classroom">Kelas</Label>
                <Select
                    value={String(classroomId ?? '')}
                    onValueChange={(v) => onChange(Number(v))}
                >
                    <SelectTrigger id="rp-classroom" className="w-44">
                        <SelectValue placeholder="Pilih kelas" />
                    </SelectTrigger>
                    <SelectContent>
                        {inGrade.map((c) => (
                            <SelectItem key={c.id} value={String(c.id)}>
                                {c.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        </div>
    );
}

export type AssignmentHeaderProps = {
    assignment: {
        id: number;
        subject: string;
        classroom: string;
        teacher: string;
        academic_year: string;
    };
    term: Term;
    terms: TermOption[];
    weights: { summative: number; mid_test: number; final_test: number };
    kktp: number;
    intervals: Interval[];
    submittedAt: string | null;
    locked: boolean;
    complete: boolean;
    can: { edit: boolean; reopen: boolean };
};

type Tab = 'assessment' | 'weights' | 'summative' | 'tests';

/**
 * Kepala halaman mapel-kelas: judul, sub-menu Penilaian · Bobot · Sumatif · Tes
 * (topbar guru di rapor-sts), pemilih jenis rapor, dan status kiriman.
 */
export function AssignmentHeader({
    props,
    active,
    title,
    actions,
}: {
    props: AssignmentHeaderProps;
    active: Tab;
    title: string;
    actions?: ReactNode;
}) {
    const { assignment, term, terms, weights, submittedAt, locked } = props;
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const query = { query: { term } };
    const tabs: { key: Tab; label: string; href: string }[] = [
        {
            key: 'assessment',
            label: 'Penilaian',
            href: ReportGradeController.show.url(assignment.id, query),
        },
        {
            key: 'weights',
            label: 'Bobot',
            href: ReportGradeController.weights.url(assignment.id, query),
        },
        {
            key: 'summative',
            label: 'Sumatif',
            href: ReportGradeController.summative.url(assignment.id, query),
        },
        {
            key: 'tests',
            label: current.code,
            href: ReportGradeController.tests.url(assignment.id, query),
        },
    ];
    const testWeight = term === 'mid' ? weights.mid_test : weights.final_test;
    const weightText =
        term === 'mid'
            ? `Bobot Sumatif ${weights.summative}% : STS ${weights.mid_test}%`
            : `Bobot Sumatif ${weights.summative}% : STS ${weights.mid_test}% : ${current.code} ${weights.final_test}%`;

    const switchTerm = (next: Term): void => {
        const target = tabs.find((t) => t.key === active);

        router.get(
            (target?.href ?? '').split('?')[0],
            { term: next },
            { preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="space-y-3">
            <PageHeader
                title={title}
                description={`${assignment.subject} · ${assignment.classroom} · ${assignment.teacher} · ${weightText}`}
                actions={actions}
            />
            <div className="flex flex-wrap items-center gap-3">
                <nav
                    aria-label="Menu mapel-kelas"
                    className="flex max-w-full flex-wrap gap-0.5 rounded-lg border bg-card p-1"
                >
                    {tabs.map((t) => (
                        <Link
                            key={t.key}
                            href={t.href}
                            aria-current={t.key === active ? 'page' : undefined}
                            preserveScroll
                            className={cn(
                                'rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                t.key === active
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {t.key === 'tests' ? `Tes ${t.label}` : t.label}
                        </Link>
                    ))}
                </nav>
                <TermTabs terms={terms} term={term} onChange={switchTerm} />
                {submittedAt !== null ? (
                    <StatusBadge variant="success">
                        Terkirim {formatDateTime(submittedAt)}
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="destructive">Belum kirim</StatusBadge>
                )}
                {locked && (
                    <StatusBadge variant="attention">
                        <Lock className="mr-1 inline size-3" />
                        Kelas dikunci wali kelas
                    </StatusBadge>
                )}
                {active === 'tests' && testWeight === 0 && (
                    <StatusBadge variant="muted">
                        Bobot tes {current.code} 0%: tidak dihitung
                    </StatusBadge>
                )}
            </div>
        </div>
    );
}

/**
 * Dialog unggah Excel (rapor-sts FR-NIL-06/12, FR-WAL-02): unduh template berisi daftar siswa,
 * isi, lalu unggah. Baris gagal dilaporkan lewat toast; > 20% gagal → berkas dibatalkan.
 */
export function ExcelImportDialog({
    open,
    onOpenChange,
    title,
    description,
    templateUrl,
    uploadUrl,
    term,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    templateUrl: string;
    uploadUrl: string;
    term: Term;
}) {
    const form = useForm<{ term: Term; file: File | null }>({
        term,
        file: null,
    });

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.transform((data) => ({ ...data, term }));
        form.post(uploadUrl, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    const fileErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('file'))
        .map(([, message]) => message);

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    form.reset();
                    form.clearErrors();
                }

                onOpenChange(next);
            }}
            title={title}
            description={description}
            onSubmit={submit}
            processing={form.processing}
            submitLabel="Unggah"
        >
            <ol className="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                <li>
                    Unduh{' '}
                    <a
                        href={templateUrl}
                        className="font-medium text-primary underline underline-offset-2"
                    >
                        template Excel
                    </a>{' '}
                    (sudah berisi daftar siswa dan nilai yang ada).
                </li>
                <li>
                    Isi kolom nilai. Jangan ubah kolom ID. Kosong = belum
                    dinilai.
                </li>
                <li>Unggah berkasnya di sini (.xlsx, maks. 2 MB).</li>
            </ol>
            <div className="space-y-2">
                <Label htmlFor="excel-file">Berkas Excel</Label>
                <Input
                    id="excel-file"
                    type="file"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    onChange={(e) =>
                        form.setData('file', e.target.files?.[0] ?? null)
                    }
                />
                {fileErrors.map((message) => (
                    <InputError key={message} message={message} />
                ))}
            </div>
        </FormDialog>
    );
}
