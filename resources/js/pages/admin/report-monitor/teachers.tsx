import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import ReportMonitorController from '@/actions/App/Http/Controllers/Admin/ReportMonitorController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import type { Term, TermOption } from '@/components/report/report-shared';
import { TermTabs } from '@/components/report/report-shared';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Props = {
    rows: {
        teacher: string;
        assignments: number;
        scopes: number;
        summative_filled: number;
        test_filled: number;
        submitted: number;
        percent: number;
        last_submitted_at: string | null;
    }[];
    term: Term;
    terms: TermOption[];
};

/**
 * Kinerja Input Guru (rapor-sts, hanya lihat): per guru jumlah mapel-kelas, LM, sumatif & tes
 * lengkap, dan yang sudah dikirim. Urut dari progres terendah.
 */
export default function ReportMonitorTeachers({ rows, term, terms }: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Kinerja Input Guru',
                    href: ReportMonitorController.teachers.url(),
                },
            ]}
        >
            <Head title="Kinerja Input Guru" />

            <div className="@container space-y-4">
                <PageHeader
                    title={`Kinerja Input Guru · ${current.code}`}
                    description="Progres pengisian dan pengiriman nilai per guru, urut dari yang paling sedikit terkirim."
                />
                <TermTabs
                    terms={terms}
                    term={term}
                    onChange={(t) =>
                        router.get(
                            ReportMonitorController.teachers.url(),
                            { term: t },
                            { preserveScroll: true, replace: true },
                        )
                    }
                />

                {rows.length === 0 ? (
                    <EmptyState
                        title="Belum ada pembagian mengajar"
                        description="Data muncul setelah operator mengatur pembagian mengajar semester ini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full min-w-max border-collapse text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className="w-10 px-2 py-2">No</th>
                                    <th className="min-w-56 px-3 py-2">Guru</th>
                                    <th className="px-2 py-2">Mapel-kelas</th>
                                    <th className="px-2 py-2">Jumlah SUM</th>
                                    <th className="px-2 py-2">
                                        Sumatif lengkap
                                    </th>
                                    <th className="px-2 py-2">
                                        {current.code} lengkap
                                    </th>
                                    <th className="px-2 py-2">Terkirim</th>
                                    <th className="px-2 py-2">
                                        Kirim terakhir
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r, i) => (
                                    <tr
                                        key={r.teacher}
                                        className="border-b last:border-b-0"
                                    >
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {i + 1}
                                        </td>
                                        <th
                                            scope="row"
                                            className="px-3 py-2 text-left font-medium"
                                        >
                                            {r.teacher}
                                        </th>
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {r.assignments}
                                        </td>
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {r.scopes}
                                        </td>
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {r.summative_filled}/{r.assignments}
                                        </td>
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {r.test_filled}/{r.assignments}
                                        </td>
                                        <td className="px-2 py-2 text-center">
                                            <StatusBadge
                                                variant={
                                                    r.percent === 100
                                                        ? 'success'
                                                        : r.percent === 0
                                                          ? 'destructive'
                                                          : 'warning'
                                                }
                                            >
                                                {r.submitted}/{r.assignments} (
                                                {r.percent}%)
                                            </StatusBadge>
                                        </td>
                                        <td className="px-2 py-2 text-center text-muted-foreground">
                                            {r.last_submitted_at
                                                ? formatDateTime(
                                                      r.last_submitted_at,
                                                  )
                                                : '–'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}

ReportMonitorTeachers.layout = (page: ReactNode) => page;
