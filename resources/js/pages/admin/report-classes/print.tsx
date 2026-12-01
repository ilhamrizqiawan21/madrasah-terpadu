import { Head, router } from '@inertiajs/react';
import {
    BookOpen,
    FileSpreadsheet,
    FileText,
    IdCard,
    Printer,
    Send,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import ReportClassController from '@/actions/App/Http/Controllers/Admin/ReportClassController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import type {
    ClassroomOption,
    Term,
    TermOption,
} from '@/components/report/report-shared';
import { ClassroomPicker, TermTabs } from '@/components/report/report-shared';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Props = {
    classrooms: ClassroomOption[];
    classroom: ClassroomOption | null;
    term: Term;
    terms: TermOption[];
    students: {
        id: number;
        nis: string;
        nisn: string | null;
        name: string;
        published_at: string | null;
    }[];
    locked: boolean;
    can: { publish: boolean };
};

/**
 * Cetak Rapor (rapor-sts layar 07): rapor per siswa, semua rapor (satu PDF), leger PDF/Excel,
 * dan terbitkan ke portal wali murid setelah kelas dikunci. Kepala membuka halaman ini sebagai Lihat Rapor.
 */
export default function ReportClassPrint({
    classrooms,
    classroom,
    term,
    terms,
    students,
    locked,
    can,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const [publishOpen, setPublishOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const title = can.publish ? `Cetak Rapor ${current.code}` : 'Lihat Rapor';
    const published = students.filter((s) => s.published_at !== null).length;

    const visit = (query: { classroom_id?: number; term?: Term }): void =>
        router.get(
            ReportClassController.print.url(),
            { classroom_id: classroom?.id, term, ...query },
            { preserveScroll: true, replace: true },
        );

    const pdfUrl = (studentId?: number): string =>
        classroom === null
            ? '#'
            : ReportClassController.pdf.url(classroom.id, {
                  query: { term, student_id: studentId },
              });
    const identityUrl = (
        jenis: 'sampul' | 'identitas',
        studentId?: number,
    ): string =>
        classroom === null
            ? '#'
            : ReportClassController.identity.url(classroom.id, {
                  query: { term, jenis, student_id: studentId },
              });
    const ledgerUrl = (format: 'pdf' | 'excel'): string =>
        classroom === null
            ? '#'
            : ReportClassController.ledger.url(classroom.id, {
                  query: { term, format },
              });

    const publish = (): void => {
        if (classroom === null) {
            return;
        }

        router.post(
            ReportClassController.publish.url(classroom.id),
            { term },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => setPublishOpen(false),
            },
        );
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                { title, href: ReportClassController.print.url() },
            ]}
        >
            <Head title={title} />

            <div className="@container space-y-4">
                <PageHeader
                    title={title}
                    description={
                        classroom
                            ? `${classroom.name} · ${students.length} siswa${published > 0 ? ` · ${published} rapor terbit di portal wali` : ''}`
                            : undefined
                    }
                    actions={
                        classroom !== null &&
                        students.length > 0 && (
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="soft">
                                    <a
                                        href={pdfUrl()}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Printer
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Semua Rapor
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a
                                        href={identityUrl('sampul')}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <BookOpen
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Sampul
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a
                                        href={identityUrl('identitas')}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <IdCard
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Identitas
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a
                                        href={ledgerUrl('pdf')}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Leger PDF
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a href={ledgerUrl('excel')}>
                                        <FileSpreadsheet
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Leger Excel
                                    </a>
                                </Button>
                                {can.publish && (
                                    <Button
                                        onClick={() => setPublishOpen(true)}
                                        disabled={!locked}
                                        title={
                                            locked
                                                ? undefined
                                                : 'Kunci nilai kelas di Status Nilai lebih dulu'
                                        }
                                    >
                                        <Send
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Terbitkan ke wali murid
                                    </Button>
                                )}
                            </div>
                        )
                    }
                />

                {classrooms.length === 0 ? (
                    <EmptyState
                        title="Belum ada kelas"
                        description="Cetak rapor tersedia untuk wali kelas, operator, dan kepala madrasah."
                    />
                ) : (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            <ClassroomPicker
                                classrooms={classrooms}
                                classroomId={classroom?.id ?? null}
                                onChange={(id) => visit({ classroom_id: id })}
                            />
                            <TermTabs
                                terms={terms}
                                term={term}
                                onChange={(t) => visit({ term: t })}
                            />
                            {locked ? (
                                <StatusBadge variant="success">
                                    Nilai dikunci: siap cetak
                                </StatusBadge>
                            ) : (
                                <StatusBadge variant="warning">
                                    Belum dikunci: cetak untuk peninjauan
                                </StatusBadge>
                            )}
                        </div>

                        {students.length === 0 ? (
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
                                                #
                                            </th>
                                            <th className="px-3 py-2">NISN</th>
                                            <th className="min-w-56 px-3 py-2">
                                                Nama
                                            </th>
                                            <th className="px-3 py-2">
                                                Portal wali
                                            </th>
                                            <th className="px-2 py-2">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {students.map((s, i) => (
                                            <tr
                                                key={s.id}
                                                className="border-b last:border-b-0"
                                            >
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {i + 1}
                                                </td>
                                                <td className="px-3 py-2 tabular-nums">
                                                    {s.nisn ?? s.nis}
                                                </td>
                                                <th
                                                    scope="row"
                                                    className="px-3 py-2 text-left font-medium"
                                                >
                                                    {s.name}
                                                </th>
                                                <td className="px-3 py-2">
                                                    {s.published_at ? (
                                                        <StatusBadge variant="success">
                                                            Terbit{' '}
                                                            {formatDateTime(
                                                                s.published_at,
                                                            )}
                                                        </StatusBadge>
                                                    ) : (
                                                        <span className="text-muted-foreground">
                                                            Belum terbit
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2 text-center">
                                                    <div className="flex justify-center gap-1 whitespace-nowrap">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                        >
                                                            <a
                                                                href={pdfUrl(
                                                                    s.id,
                                                                )}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                <Printer
                                                                    className="size-4"
                                                                    strokeWidth={
                                                                        1.75
                                                                    }
                                                                />
                                                                Rapor{' '}
                                                                {current.code}
                                                            </a>
                                                        </Button>
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="ghost"
                                                        >
                                                            <a
                                                                href={identityUrl(
                                                                    'sampul',
                                                                    s.id,
                                                                )}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                Sampul
                                                            </a>
                                                        </Button>
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="ghost"
                                                        >
                                                            <a
                                                                href={identityUrl(
                                                                    'identitas',
                                                                    s.id,
                                                                )}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                Identitas
                                                            </a>
                                                        </Button>
                                                    </div>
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

            <ConfirmDialog
                open={publishOpen}
                onOpenChange={setPublishOpen}
                title={`Terbitkan rapor ${current.code} ke wali murid?`}
                description="PDF rapor tiap siswa disimpan dan bisa diunduh wali murid di portal. Rapor jenis yang sama yang sudah terbit akan diganti."
                confirmLabel="Terbitkan"
                loading={busy}
                onConfirm={publish}
            />
        </StaffLayout>
    );
}

ReportClassPrint.layout = (page: ReactNode) => page;
