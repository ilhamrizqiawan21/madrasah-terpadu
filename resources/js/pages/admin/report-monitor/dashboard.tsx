import { Head, Link, router } from '@inertiajs/react';
import { FileSpreadsheet, FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import ReportMonitorController from '@/actions/App/Http/Controllers/Admin/ReportMonitorController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import type { Term, TermOption } from '@/components/report/report-shared';
import { TermTabs, displayScore } from '@/components/report/report-shared';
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

type Props = {
    stats: {
        submitted: number;
        total: number;
        percent: number;
        teachers_pending: number;
        teachers_total: number;
        locked: number;
        classes: number;
        average: string | null;
    };
    classes: {
        id: number;
        name: string;
        grade: string;
        homeroom: string | null;
        submitted: number;
        total: number;
        locked: boolean;
        average: string | null;
        below_students: number;
    }[];
    pending: {
        teacher: string;
        subject: string;
        classes: string[];
        missing: string;
    }[];
    distribution: {
        grade: string;
        very_good: number;
        good: number;
        fair: number;
        not_achieved: number;
        count: number;
    }[];
    grades: string[];
    grade: string;
    term: Term;
    terms: TermOption[];
};

const ALL = 'all';

const LEVELS = [
    { key: 'very_good', label: 'Sangat Baik', className: 'bg-success' },
    { key: 'good', label: 'Baik', className: 'bg-primary' },
    { key: 'fair', label: 'Cukup', className: 'bg-warning' },
    {
        key: 'not_achieved',
        label: 'Belum Tercapai',
        className: 'bg-destructive',
    },
] as const;

/**
 * Pemantauan Nilai untuk kepala madrasah (rapor-sts layar 16, hanya lihat): % nilai terkirim,
 * guru belum kirim, kelas dikunci, rerata; progres per kelas; daftar guru belum kirim; sebaran ketercapaian.
 */
export default function ReportMonitorDashboard({
    stats,
    classes,
    pending,
    distribution,
    grades,
    grade,
    term,
    terms,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const query = { term, grade: grade || undefined };

    const visit = (next: { term?: Term; grade?: string }): void =>
        router.get(
            ReportMonitorController.dashboard.url(),
            { ...query, ...next },
            { preserveScroll: true, replace: true },
        );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Pemantauan Nilai',
                    href: ReportMonitorController.dashboard.url(),
                },
            ]}
        >
            <Head title="Pemantauan Nilai" />

            <div className="@container space-y-4">
                <PageHeader
                    title={`Pemantauan Nilai ${current.code}`}
                    description="Hanya lihat. Data diperbarui setiap kali halaman dibuka."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <a
                                    href={ReportMonitorController.export.url({
                                        query: { ...query, format: 'excel' },
                                    })}
                                >
                                    <FileSpreadsheet
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Unduh Rekap Excel
                                </a>
                            </Button>
                            <Button asChild variant="outline">
                                <a
                                    href={ReportMonitorController.export.url({
                                        query: { ...query, format: 'pdf' },
                                    })}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <FileText
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Unduh Rekap PDF
                                </a>
                            </Button>
                        </div>
                    }
                />

                <div className="flex flex-wrap items-end gap-3">
                    <div className="space-y-2">
                        <Label htmlFor="mon-grade">Tingkat</Label>
                        <Select
                            value={grade === '' ? ALL : grade}
                            onValueChange={(v) =>
                                visit({ grade: v === ALL ? '' : v })
                            }
                        >
                            <SelectTrigger id="mon-grade" className="w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    Semua tingkat
                                </SelectItem>
                                {grades.map((g) => (
                                    <SelectItem key={g} value={g}>
                                        {g}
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

                <div className="grid gap-3 @2xl:grid-cols-2 @5xl:grid-cols-4">
                    <StatTile
                        label="Nilai terkirim"
                        value={`${stats.percent}%`}
                        hint={`${stats.submitted} dari ${stats.total} mapel-kelas`}
                    />
                    <StatTile
                        label="Guru belum kirim"
                        value={stats.teachers_pending}
                        hint={`dari ${stats.teachers_total} guru`}
                        tone={
                            stats.teachers_pending > 0
                                ? 'text-destructive'
                                : undefined
                        }
                    />
                    <StatTile
                        label="Kelas dikunci walas"
                        value={`${stats.locked} / ${stats.classes}`}
                        hint="siap cetak rapor"
                    />
                    <StatTile
                        label={`Rata-rata nilai ${current.code}`}
                        value={displayScore(stats.average)}
                        hint="dari mapel yang sudah dikirim"
                    />
                </div>

                <section className="space-y-2">
                    <h2 className="text-base font-semibold">
                        Progres per Kelas
                    </h2>
                    {classes.length === 0 ? (
                        <EmptyState
                            title="Belum ada kelas"
                            description="Kelas semester ini belum dibuat."
                        />
                    ) : (
                        <div className="overflow-x-auto rounded-xl border bg-card">
                            <table className="w-full min-w-max border-collapse text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-3 py-2">Kelas</th>
                                        <th className="px-3 py-2">
                                            Wali Kelas
                                        </th>
                                        <th className="px-2 py-2">
                                            Mapel terkirim
                                        </th>
                                        <th className="px-2 py-2">
                                            Status Walas
                                        </th>
                                        <th className="px-2 py-2">Rerata</th>
                                        <th className="px-2 py-2">
                                            Belum Tercapai
                                        </th>
                                        <th className="px-2 py-2">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {classes.map((c) => (
                                        <tr
                                            key={c.id}
                                            className="border-b last:border-b-0"
                                        >
                                            <th
                                                scope="row"
                                                className="px-3 py-2 text-left font-medium"
                                            >
                                                {c.name}
                                            </th>
                                            <td className="px-3 py-2">
                                                {c.homeroom ?? '–'}
                                            </td>
                                            <td className="px-2 py-2 text-center tabular-nums">
                                                {c.submitted}/{c.total}
                                            </td>
                                            <td className="px-2 py-2 text-center">
                                                {c.locked ? (
                                                    <StatusBadge variant="success">
                                                        Dikunci
                                                    </StatusBadge>
                                                ) : (
                                                    <StatusBadge variant="muted">
                                                        Belum dikunci
                                                    </StatusBadge>
                                                )}
                                            </td>
                                            <td className="px-2 py-2 text-center tabular-nums">
                                                {displayScore(c.average)}
                                            </td>
                                            <td className="px-2 py-2 text-center tabular-nums">
                                                {c.average === null
                                                    ? '–'
                                                    : `${c.below_students} siswa`}
                                            </td>
                                            <td className="px-2 py-2 text-center">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="ghost"
                                                >
                                                    <Link
                                                        href={ReportMonitorController.ledger.url(
                                                            {
                                                                query: {
                                                                    classroom_id:
                                                                        c.id,
                                                                    term,
                                                                },
                                                            },
                                                        )}
                                                    >
                                                        Lihat
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <div className="grid gap-4 @5xl:grid-cols-2">
                    <section className="space-y-2">
                        <h2 className="text-base font-semibold">
                            Guru Belum Mengirim Nilai
                        </h2>
                        {pending.length === 0 ? (
                            <p className="rounded-xl border bg-card px-4 py-6 text-center text-sm text-muted-foreground">
                                Semua guru sudah mengirim nilai {current.code}.
                            </p>
                        ) : (
                            <div className="overflow-x-auto rounded-xl border bg-card">
                                <table className="w-full border-collapse text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-3 py-2">Guru</th>
                                            <th className="px-3 py-2">Mapel</th>
                                            <th className="px-3 py-2">Kelas</th>
                                            <th className="px-3 py-2">
                                                Belum diisi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {pending.map((p) => (
                                            <tr
                                                key={`${p.teacher}-${p.subject}`}
                                                className="border-b last:border-b-0"
                                            >
                                                <td className="px-3 py-2">
                                                    {p.teacher}
                                                </td>
                                                <td className="px-3 py-2 text-left">
                                                    {p.subject}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {p.classes.join(', ')}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {p.missing}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>

                    <section className="space-y-2">
                        <h2 className="text-base font-semibold">
                            Sebaran Ketercapaian per Tingkat
                        </h2>
                        <div className="space-y-3 rounded-xl border bg-card p-4">
                            {distribution.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada mapel yang mengirim nilai.
                                </p>
                            ) : (
                                distribution.map((d) => (
                                    <div key={d.grade} className="space-y-1">
                                        <div className="flex justify-between text-sm">
                                            <span className="font-medium">
                                                Tingkat {d.grade}
                                            </span>
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {d.count} nilai
                                            </span>
                                        </div>
                                        <div className="flex h-3 overflow-hidden rounded-full bg-muted">
                                            {LEVELS.map((l) => (
                                                <div
                                                    key={l.key}
                                                    className={l.className}
                                                    style={{
                                                        width: `${d[l.key]}%`,
                                                    }}
                                                    title={`${l.label} ${d[l.key]}%`}
                                                />
                                            ))}
                                        </div>
                                        <p className="flex flex-wrap gap-x-3 text-xs text-muted-foreground tabular-nums">
                                            {LEVELS.map((l) => (
                                                <span key={l.key}>
                                                    {l.label} {d[l.key]}%
                                                </span>
                                            ))}
                                        </p>
                                    </div>
                                ))
                            )}
                            <p className="text-xs text-muted-foreground">
                                Dihitung dari nilai rapor {current.code} yang
                                sudah dikirim terhadap interval ketercapaian
                                (KKTP) tiap mapel.
                            </p>
                        </div>
                    </section>
                </div>
            </div>
        </StaffLayout>
    );
}

ReportMonitorDashboard.layout = (page: ReactNode) => page;
