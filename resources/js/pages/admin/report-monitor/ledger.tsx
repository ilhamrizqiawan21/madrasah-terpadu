import { Head, router } from '@inertiajs/react';
import { FileSpreadsheet, FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import ReportClassController from '@/actions/App/Http/Controllers/Admin/ReportClassController';
import ReportMonitorController from '@/actions/App/Http/Controllers/Admin/ReportMonitorController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import type {
    ClassroomOption,
    Term,
    TermOption,
} from '@/components/report/report-shared';
import {
    ClassroomPicker,
    TermTabs,
    displayScore,
} from '@/components/report/report-shared';
import { Button } from '@/components/ui/button';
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

type Mode = 'report' | 'summative' | 'test';

type Ledger = {
    classroom: string;
    term_code: string;
    year: string;
    mode: Mode;
    mode_label: string;
    homeroom: string | null;
    submitted: number;
    subjects: {
        code: string;
        name: string;
        kktp: number;
        average: string | null;
    }[];
    rows: {
        nisn: string | null;
        nis: string;
        name: string;
        scores: (number | null)[];
        below: boolean[];
        total: number | null;
        average: string | null;
        rank: number | null;
    }[];
};

type Props = {
    classrooms: ClassroomOption[];
    classroom: ClassroomOption | null;
    ledger: Ledger | null;
    mode: Mode;
    term: Term;
    terms: TermOption[];
};

/**
 * Rekap Nilai / Leger (rapor-sts layar 17, hanya lihat): tampilan nilai rapor, rerata sumatif LM,
 * atau nilai tes; sel di bawah KKTP ditandai; unduh Excel/PDF.
 */
export default function ReportMonitorLedger({
    classrooms,
    classroom,
    ledger,
    mode,
    term,
    terms,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const modes: { value: Mode; label: string }[] = [
        { value: 'report', label: `Nilai Rapor ${current.code}` },
        { value: 'summative', label: 'Rerata Sumatif LM' },
        { value: 'test', label: `Nilai Tes ${current.code}` },
    ];

    const visit = (next: {
        classroom_id?: number;
        term?: Term;
        mode?: Mode;
    }): void =>
        router.get(
            ReportMonitorController.ledger.url(),
            { classroom_id: classroom?.id, term, mode, ...next },
            { preserveScroll: true, replace: true },
        );

    const download = (format: 'pdf' | 'excel'): string =>
        classroom === null
            ? '#'
            : ReportClassController.ledger.url(classroom.id, {
                  query: { term, format, mode },
              });

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Rekap Nilai',
                    href: ReportMonitorController.ledger.url(),
                },
            ]}
        >
            <Head title="Rekap Nilai" />

            <div className="@container space-y-4">
                <PageHeader
                    title={`Rekap Nilai Rapor ${current.code} (Leger)`}
                    description={
                        ledger
                            ? `${ledger.classroom} · Wali kelas ${ledger.homeroom ?? '–'} · ${ledger.submitted} dari ${ledger.subjects.length} mapel terkirim`
                            : undefined
                    }
                    actions={
                        ledger && (
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline">
                                    <a href={download('excel')}>
                                        <FileSpreadsheet
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Unduh Excel
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a
                                        href={download('pdf')}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Unduh PDF
                                    </a>
                                </Button>
                            </div>
                        )
                    }
                />

                {classrooms.length === 0 ? (
                    <EmptyState
                        title="Belum ada kelas"
                        description="Kelas semester ini belum dibuat."
                    />
                ) : (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            <ClassroomPicker
                                classrooms={classrooms}
                                classroomId={classroom?.id ?? null}
                                onChange={(id) => visit({ classroom_id: id })}
                            />
                            <div className="space-y-2">
                                <Label htmlFor="ledger-mode">Tampilkan</Label>
                                <Select
                                    value={mode}
                                    onValueChange={(v) =>
                                        visit({ mode: v as Mode })
                                    }
                                >
                                    <SelectTrigger
                                        id="ledger-mode"
                                        className="w-52"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {modes.map((m) => (
                                            <SelectItem
                                                key={m.value}
                                                value={m.value}
                                            >
                                                {m.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <TermTabs
                                terms={terms}
                                term={term}
                                onChange={(t) => visit({ term: t })}
                            />
                        </div>

                        {ledger === null || ledger.rows.length === 0 ? (
                            <EmptyState
                                title="Belum ada data"
                                description="Leger terisi setelah ada siswa dan pembagian mengajar di kelas ini."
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
                                                Nama
                                            </th>
                                            {ledger.subjects.map((s) => (
                                                <th
                                                    key={s.code + s.name}
                                                    className="px-2 py-2"
                                                    title={`${s.name} · KKTP ${s.kktp}`}
                                                >
                                                    {s.code || s.name}
                                                </th>
                                            ))}
                                            <th className="px-2 py-2">
                                                Jumlah
                                            </th>
                                            <th className="px-2 py-2">
                                                Rerata
                                            </th>
                                            <th className="px-2 py-2">Rank</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {ledger.rows.map((r, i) => (
                                            <tr
                                                key={r.nis + r.name}
                                                className="border-b last:border-b-0"
                                            >
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {i + 1}
                                                </td>
                                                <th
                                                    scope="row"
                                                    className="px-3 py-2 text-left font-medium"
                                                >
                                                    {r.name}
                                                </th>
                                                {r.scores.map((score, idx) => (
                                                    <td
                                                        key={idx}
                                                        className={
                                                            r.below[idx]
                                                                ? 'bg-destructive/10 px-2 py-2 text-center font-semibold text-destructive tabular-nums'
                                                                : 'px-2 py-2 text-center tabular-nums'
                                                        }
                                                    >
                                                        {displayScore(score)}
                                                    </td>
                                                ))}
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {displayScore(r.total)}
                                                </td>
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {displayScore(r.average)}
                                                </td>
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {r.rank ?? '–'}
                                                </td>
                                            </tr>
                                        ))}
                                        <tr className="border-t bg-muted/40 font-semibold">
                                            <td />
                                            <th
                                                scope="row"
                                                className="px-3 py-2 text-left"
                                            >
                                                Rerata kelas
                                            </th>
                                            {ledger.subjects.map((s) => (
                                                <td
                                                    key={s.code + s.name}
                                                    className="px-2 py-2 text-center tabular-nums"
                                                >
                                                    {displayScore(s.average)}
                                                </td>
                                            ))}
                                            <td colSpan={3} />
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <p className="flex flex-wrap gap-x-4 text-xs text-muted-foreground">
                            <span>
                                <span className="font-semibold text-destructive">
                                    Merah
                                </span>{' '}
                                = di bawah KKTP mapel
                            </span>
                            <span>– = nilai belum lengkap</span>
                            <span>
                                Rank hanya untuk informasi internal, tidak
                                dicetak di rapor
                            </span>
                        </p>
                    </>
                )}
            </div>
        </StaffLayout>
    );
}

ReportMonitorLedger.layout = (page: ReactNode) => page;
