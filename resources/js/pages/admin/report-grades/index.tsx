import { Head, Link, router } from '@inertiajs/react';
import { Check, ChevronRight, X } from 'lucide-react';
import type { ReactNode } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import type { Term, TermOption } from '@/components/report/report-shared';
import { TermTabs } from '@/components/report/report-shared';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Group = {
    subject: string;
    code: string;
    items: {
        id: number;
        classroom: string;
        teacher: string;
        scopes_count: number;
        submitted: boolean;
    }[];
};

type Props = {
    groups: Group[];
    term: Term;
    terms: TermOption[];
    showTeacher: boolean;
};

/**
 * Penilaian Rapor (rapor-sts FR-NIL-01): mapel yang diampu dikelompokkan per mapel, tiap kelas
 * dengan tanda ✓ terkirim / ✕ belum kirim. Pilih kelas untuk membuka Penilaian.
 */
export default function ReportGradeIndex({
    groups,
    term,
    terms,
    showTeacher,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const total = groups.reduce((n, g) => n + g.items.length, 0);
    const sent = groups.reduce(
        (n, g) => n + g.items.filter((i) => i.submitted).length,
        0,
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Penilaian Rapor',
                    href: ReportGradeController.index.url(),
                },
            ]}
        >
            <Head title="Penilaian Rapor" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Penilaian Rapor"
                    description="Pilih mapel dan kelas, lalu isi Bobot, nilai Sumatif per lingkup materi, nilai tes, dan kirim nilai ke wali kelas."
                />

                <div className="flex flex-wrap items-center gap-3">
                    <TermTabs
                        terms={terms}
                        term={term}
                        onChange={(next) =>
                            router.get(
                                ReportGradeController.index.url(),
                                { term: next },
                                { preserveScroll: true, replace: true },
                            )
                        }
                    />
                    {total > 0 && (
                        <span className="text-sm text-muted-foreground tabular-nums">
                            {sent} dari {total} mapel-kelas terkirim (
                            {current.code})
                        </span>
                    )}
                </div>

                {groups.length === 0 ? (
                    <EmptyState
                        title="Belum ada mapel yang diampu"
                        description="Mapel muncul setelah operator mengatur pembagian mengajar untuk semester ini."
                    />
                ) : (
                    <div className="grid gap-4 @3xl:grid-cols-2">
                        {groups.map((g) => (
                            <section
                                key={g.subject}
                                className="rounded-xl border bg-card"
                            >
                                <h2 className="border-b px-4 py-3 text-sm font-semibold">
                                    {g.code ? `${g.code} – ` : ''}
                                    {g.subject}
                                </h2>
                                <ul className="divide-y">
                                    {g.items.map((item) => (
                                        <li key={item.id}>
                                            <Link
                                                href={ReportGradeController.show.url(
                                                    item.id,
                                                    { query: { term } },
                                                )}
                                                className="flex items-center gap-3 px-4 py-2.5 text-sm hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none"
                                            >
                                                {item.submitted ? (
                                                    <Check
                                                        className="size-4 shrink-0 text-success"
                                                        aria-label="Terkirim"
                                                    />
                                                ) : (
                                                    <X
                                                        className="size-4 shrink-0 text-destructive"
                                                        aria-label="Belum kirim"
                                                    />
                                                )}
                                                <span className="min-w-0 flex-1">
                                                    <span className="font-medium">
                                                        {item.classroom}
                                                    </span>
                                                    <span className="block truncate text-xs text-muted-foreground">
                                                        {item.scopes_count} SUM
                                                        {showTeacher &&
                                                            ` · ${item.teacher}`}
                                                    </span>
                                                </span>
                                                <ChevronRight className="size-4 text-muted-foreground" />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}

ReportGradeIndex.layout = (page: ReactNode) => page;
