import { Head, Link, router } from '@inertiajs/react';
import { Check, Lock, LockOpen, Undo2, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Fragment, useState } from 'react';
import ReportClassController from '@/actions/App/Http/Controllers/Admin/ReportClassController';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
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

type StatusRow = {
    id: number;
    subject: string;
    code: string;
    group: string | null;
    teacher: string;
    scopes: number;
    summative_filled: boolean;
    test_filled: boolean;
    test_weight: number;
    submitted: boolean;
    submitted_at: string | null;
};

type Props = {
    classrooms: ClassroomOption[];
    classroom: ClassroomOption | null;
    term: Term;
    terms: TermOption[];
    status: {
        rows: StatusRow[];
        progress: { summative: number; test: number; submitted: number };
    };
    lock: { locked_at: string; by: string } | null;
    can: { manage: boolean; unlock: boolean };
};

type Numbered = {
    number: number | null;
    letter: string | null;
    header: string | null;
    row: StatusRow;
};

/** Mapel segrup (mis. PAI) tampil sebagai judul bernomor + sub-mapel A., B., seperti rapor RDM. */
function numberRows(rows: StatusRow[]): Numbered[] {
    const out: Numbered[] = [];
    let number = 0;
    let lastGroup: string | null = null;
    let letter = 0;

    for (const row of rows) {
        if (row.group && row.group === lastGroup) {
            letter += 1;
            out.push({
                number: null,
                letter: String.fromCharCode(65 + letter),
                header: null,
                row,
            });
            continue;
        }

        number += 1;
        lastGroup = row.group;
        letter = 0;
        out.push(
            row.group
                ? { number, letter: 'A', header: row.group, row }
                : { number, letter: null, header: null, row },
        );
    }

    return out;
}

function Progress({ label, value }: { label: string; value: number }) {
    return (
        <div className="space-y-1.5">
            <div className="flex items-baseline justify-between gap-2">
                <span className="text-xs font-medium text-muted-foreground">
                    {label}
                </span>
                <span className="text-sm font-semibold text-foreground tabular-nums">
                    {value}%
                </span>
            </div>
            <div
                role="progressbar"
                aria-label={label}
                aria-valuenow={value}
                aria-valuemin={0}
                aria-valuemax={100}
                className="h-2 overflow-hidden rounded-full bg-muted"
            >
                <div
                    className="h-full rounded-full bg-primary transition-[width]"
                    style={{ width: `${value}%` }}
                />
            </div>
        </div>
    );
}

/**
 * Status Nilai (rapor-sts layar 06): progres sumatif & tes, status kirim tiap mapel, batal kirim,
 * dan kunci kelas (hanya bila semua mapel terkirim). Wali kelas: kelasnya; operator: semua.
 */
export default function ReportClassStatus({
    classrooms,
    classroom,
    term,
    terms,
    status,
    lock,
    can,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const [confirm, setConfirm] = useState<'lock' | 'unlock' | null>(null);
    const [reopening, setReopening] = useState<StatusRow | null>(null);
    const [busy, setBusy] = useState(false);
    const pending = status.rows.filter((r) => !r.submitted);
    const numbered = numberRows(status.rows);

    const visit = (query: { classroom_id?: number; term?: Term }): void =>
        router.get(
            ReportClassController.status.url(),
            { classroom_id: classroom?.id, term, ...query },
            { preserveScroll: true, replace: true },
        );

    const options = (done: () => void) => ({
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: done,
    });

    const toggleLock = (): void => {
        if (classroom === null || confirm === null) {
            return;
        }

        if (confirm === 'lock') {
            router.post(
                ReportClassController.lock.url(classroom.id),
                { term },
                options(() => setConfirm(null)),
            );
        } else {
            router.delete(ReportClassController.unlock.url(classroom.id), {
                ...options(() => setConfirm(null)),
                data: { term },
            });
        }
    };

    const reopen = (): void => {
        if (!reopening) {
            return;
        }

        router.delete(ReportGradeController.reopen.url(reopening.id), {
            ...options(() => setReopening(null)),
            data: { term },
        });
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Status Nilai',
                    href: ReportClassController.status.url(),
                },
            ]}
        >
            <Head title="Status Nilai" />

            <div className="@container space-y-4">
                <PageHeader
                    title={`Status Nilai Rapor ${current.code}`}
                    description={
                        classroom
                            ? `${classroom.name} · Wali kelas ${classroom.homeroom ?? '—'}`
                            : undefined
                    }
                    actions={
                        classroom !== null && (
                            <div className="flex flex-wrap gap-2">
                                {lock === null && can.manage && (
                                    <Button
                                        onClick={() => setConfirm('lock')}
                                        disabled={
                                            pending.length > 0 ||
                                            status.rows.length === 0
                                        }
                                        title={
                                            pending.length > 0
                                                ? `${pending.length} mapel belum mengirim nilai`
                                                : undefined
                                        }
                                    >
                                        <Lock
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Kunci nilai kelas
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
                        title="Belum ada kelas"
                        description="Status nilai tersedia untuk wali kelas dan operator."
                    />
                ) : (
                    <>
                        <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 shadow-xs sm:flex-row sm:items-end sm:justify-between">
                            <div className="flex flex-wrap items-end gap-3">
                                <ClassroomPicker
                                    classrooms={classrooms}
                                    classroomId={classroom?.id ?? null}
                                    onChange={(id) =>
                                        visit({ classroom_id: id })
                                    }
                                />
                                <TermTabs
                                    terms={terms}
                                    term={term}
                                    onChange={(t) => visit({ term: t })}
                                />
                            </div>
                            <div className="flex items-center sm:pb-1">
                                {lock !== null ? (
                                    <StatusBadge variant="attention">
                                        Dikunci {lock.by} ·{' '}
                                        {formatDateTime(lock.locked_at)}
                                    </StatusBadge>
                                ) : (
                                    <StatusBadge variant="destructive">
                                        Belum dikunci walas
                                    </StatusBadge>
                                )}
                            </div>
                        </div>

                        <section className="grid gap-5 rounded-xl border border-border bg-card p-4 shadow-xs @2xl:grid-cols-3">
                            <Progress
                                label="Sumatif Lingkup Materi"
                                value={status.progress.summative}
                            />
                            <Progress
                                label={`Nilai ${current.code}`}
                                value={status.progress.test}
                            />
                            <Progress
                                label="Mapel terkirim"
                                value={status.progress.submitted}
                            />
                        </section>

                        {status.rows.length === 0 ? (
                            <EmptyState
                                title="Belum ada pembagian mengajar"
                                description="Mapel muncul setelah operator mengatur pembagian mengajar kelas ini."
                            />
                        ) : (
                            <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                                <table className="w-full min-w-max border-collapse text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="w-12 px-3 py-2.5">
                                                No
                                            </th>
                                            <th className="min-w-60 px-4 py-2.5">
                                                Mapel
                                            </th>
                                            <th className="min-w-44 px-4 py-2.5">
                                                Guru
                                            </th>
                                            <th className="px-3 py-2.5">
                                                Sumatif (SUM)
                                            </th>
                                            <th className="px-3 py-2.5">
                                                {current.code}
                                            </th>
                                            <th className="px-3 py-2.5">
                                                Status
                                            </th>
                                            {can.manage && (
                                                <th className="w-32 px-3 py-2.5">
                                                    Aksi
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {numbered.map(
                                            ({
                                                number,
                                                letter,
                                                header,
                                                row,
                                            }) => (
                                                <Fragment key={row.id}>
                                                    {header && (
                                                        <tr className="border-b bg-muted/40">
                                                            <td className="px-3 py-2.5 text-center font-medium tabular-nums">
                                                                {number}
                                                            </td>
                                                            <td
                                                                colSpan={
                                                                    can.manage
                                                                        ? 6
                                                                        : 5
                                                                }
                                                                className="px-4 py-2.5 text-left font-semibold text-foreground"
                                                            >
                                                                {header}
                                                            </td>
                                                        </tr>
                                                    )}
                                                    <tr className="border-b transition-colors last:border-b-0 hover:bg-muted/20">
                                                        <td className="px-3 py-2.5 text-center text-muted-foreground tabular-nums">
                                                            {letter
                                                                ? ''
                                                                : number}
                                                        </td>
                                                        <td
                                                            className={
                                                                letter
                                                                    ? 'py-2.5 pr-4 pl-7 text-left'
                                                                    : 'px-4 py-2.5 text-left'
                                                            }
                                                        >
                                                            <Link
                                                                href={ReportGradeController.show.url(
                                                                    row.id,
                                                                    {
                                                                        query: {
                                                                            term,
                                                                        },
                                                                    },
                                                                )}
                                                                className="font-medium text-foreground hover:text-primary hover:underline"
                                                            >
                                                                {letter &&
                                                                    `${letter}. `}
                                                                {row.subject}
                                                                {row.code && (
                                                                    <span className="ml-1 font-normal text-muted-foreground">
                                                                        (
                                                                        {
                                                                            row.code
                                                                        }
                                                                        )
                                                                    </span>
                                                                )}
                                                            </Link>
                                                        </td>
                                                        <td className="px-4 py-2.5 text-left text-muted-foreground">
                                                            {row.teacher}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-center">
                                                            <div className="inline-flex items-center justify-center gap-1.5">
                                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                                    {row.scopes}{' '}
                                                                    SUM
                                                                </span>
                                                                <StatusBadge
                                                                    variant={
                                                                        row.summative_filled
                                                                            ? 'success'
                                                                            : 'muted'
                                                                    }
                                                                >
                                                                    {row.summative_filled
                                                                        ? 'Terisi'
                                                                        : 'Belum'}
                                                                </StatusBadge>
                                                            </div>
                                                        </td>
                                                        <td className="px-3 py-2.5 text-center">
                                                            {row.test_weight ===
                                                            0 ? (
                                                                <span className="text-xs text-muted-foreground">
                                                                    Bobot 0
                                                                </span>
                                                            ) : (
                                                                <StatusBadge
                                                                    variant={
                                                                        row.test_filled
                                                                            ? 'success'
                                                                            : 'muted'
                                                                    }
                                                                >
                                                                    {row.test_filled
                                                                        ? 'Terisi'
                                                                        : 'Belum'}
                                                                </StatusBadge>
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-center">
                                                            {row.submitted ? (
                                                                <StatusBadge variant="success">
                                                                    <Check className="mr-1 inline size-3" />
                                                                    Terkirim
                                                                </StatusBadge>
                                                            ) : (
                                                                <StatusBadge variant="destructive">
                                                                    <X className="mr-1 inline size-3" />
                                                                    Belum Kirim
                                                                </StatusBadge>
                                                            )}
                                                        </td>
                                                        {can.manage && (
                                                            <td className="px-3 py-2.5 text-center">
                                                                {row.submitted &&
                                                                    lock ===
                                                                        null && (
                                                                        <Button
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="h-8 whitespace-nowrap"
                                                                            onClick={() =>
                                                                                setReopening(
                                                                                    row,
                                                                                )
                                                                            }
                                                                        >
                                                                            <Undo2
                                                                                className="size-3.5"
                                                                                strokeWidth={
                                                                                    1.75
                                                                                }
                                                                            />
                                                                            Batal
                                                                            kirim
                                                                        </Button>
                                                                    )}
                                                            </td>
                                                        )}
                                                    </tr>
                                                </Fragment>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </>
                )}
            </div>

            <ConfirmDialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={
                    confirm === 'lock'
                        ? `Kunci nilai ${current.code} kelas ${classroom?.name ?? ''}?`
                        : `Buka kunci nilai ${current.code}?`
                }
                description={
                    confirm === 'lock'
                        ? 'Setelah dikunci, nilai, kehadiran, dan catatan kelas ini tidak bisa diubah sampai kunci dibuka. Rapor siap dicetak dan diterbitkan.'
                        : 'Wali kelas bisa mengubah kehadiran/catatan dan membatalkan kiriman guru lagi.'
                }
                confirmLabel={confirm === 'lock' ? 'Kunci' : 'Buka kunci'}
                loading={busy}
                onConfirm={toggleLock}
            />
            <ConfirmDialog
                open={reopening !== null}
                onOpenChange={(open) => !open && setReopening(null)}
                title={`Batalkan kiriman ${reopening?.subject ?? ''}?`}
                description={`${reopening?.teacher ?? 'Guru'} bisa memperbaiki nilai lalu mengirim ulang.`}
                confirmLabel="Batal kirim"
                loading={busy}
                onConfirm={reopen}
            />
        </StaffLayout>
    );
}

ReportClassStatus.layout = (page: ReactNode) => page;
