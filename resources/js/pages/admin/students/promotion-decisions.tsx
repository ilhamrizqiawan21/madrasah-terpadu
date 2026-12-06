import { Head, router, useForm } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import PromotionDecisionController from '@/actions/App/Http/Controllers/Admin/PromotionDecisionController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';

type Decision = 'promote' | 'retain' | 'graduate' | 'not_graduate';

type RosterRow = {
    student_id: number;
    nis: string;
    name: string;
    decision: Decision;
    note: string | null;
    saved: boolean;
};

type Props = {
    yearLabel: string | null;
    classrooms: { id: number; name: string }[];
    classroom: { id: number; name: string; final_grade: boolean } | null;
    roundOpen: boolean;
    submitted: boolean;
    submittedAt: string | null;
    reopenReason: string | null;
    decisionOptions: { value: Decision; label: string; needs_note: boolean }[];
    roster: RosterRow[];
};

type Entries = Record<number, { decision: Decision; note: string }>;

export default function PromotionDecisions({
    yearLabel,
    classrooms,
    classroom,
    roundOpen,
    submitted,
    reopenReason,
    decisionOptions,
    roster,
}: Props) {
    const [confirming, setConfirming] = useState(false);
    const [search, setSearch] = useState('');
    const [filterDecision, setFilterDecision] = useState<'all' | Decision>(
        'all',
    );
    const form = useForm<{ entries: Entries; submit: boolean }>({
        entries: Object.fromEntries(
            roster.map((r) => [
                r.student_id,
                { decision: r.decision, note: r.note ?? '' },
            ]),
        ),
        submit: false,
    });

    const editable = roundOpen && !submitted;
    const needsNote = (d: Decision): boolean =>
        decisionOptions.find((o) => o.value === d)?.needs_note ?? false;
    const counts = decisionOptions.map((o) => ({
        ...o,
        count: Object.values(form.data.entries).filter(
            (e) => e.decision === o.value,
        ).length,
    }));
    const missingNotes = Object.values(form.data.entries).some(
        (e) => needsNote(e.decision) && e.note.trim() === '',
    );

    const setEntry = (
        id: number,
        patch: Partial<{ decision: Decision; note: string }>,
    ): void =>
        form.setData('entries', {
            ...form.data.entries,
            [id]: { ...form.data.entries[id], ...patch },
        });

    const trimmedSearch = search.trim().toLowerCase();
    const visibleRoster = roster
        .map((r, index) => ({ ...r, rowNumber: index + 1 }))
        .filter((r) => {
            const entry = form.data.entries[r.student_id];
            if (
                filterDecision !== 'all' &&
                entry?.decision !== filterDecision
            ) {
                return false;
            }
            if (trimmedSearch === '') {
                return true;
            }
            return (
                r.name.toLowerCase().includes(trimmedSearch) ||
                r.nis.toLowerCase().includes(trimmedSearch)
            );
        });

    const actionButtons = editable ? (
        <div className="flex flex-wrap items-center gap-2">
            <Button
                type="button"
                variant="outline"
                disabled={form.processing}
                onClick={() => send(false)}
            >
                Simpan draf
            </Button>
            <Button
                type="button"
                disabled={form.processing || missingNotes}
                onClick={() => setConfirming(true)}
            >
                Ajukan keputusan
            </Button>
        </div>
    ) : null;

    const send = (submit: boolean): void => {
        if (classroom === null) {
            return;
        }
        form.transform((data) => ({ ...data, submit }));
        form.post(PromotionDecisionController.save.url(classroom.id), {
            preserveScroll: true,
            onFinish: () => setConfirming(false),
        });
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akademik', href: '#' },
                {
                    title: 'Keputusan Kenaikan Kelas',
                    href: PromotionDecisionController.index.url(),
                },
            ]}
        >
            <Head title="Keputusan Kenaikan Kelas" />
            <div className="space-y-4">
                <PageHeader
                    title="Keputusan Kenaikan Kelas"
                    description={`Putuskan kenaikan kelas siswa rombel perwalian Anda${yearLabel ? `, ${yearLabel}` : ''}. Admin memproses setelah Anda mengajukan; kepala sekolah meninjau.`}
                    actions={classroom !== null ? actionButtons : null}
                />

                {classroom === null ? (
                    <EmptyState
                        title="Anda bukan wali kelas"
                        description="Menu ini untuk wali kelas pada tahun ajaran aktif."
                    />
                ) : (
                    <>
                        {classrooms.length > 1 && (
                            <div className="flex flex-wrap gap-2">
                                {classrooms.map((c) => (
                                    <Button
                                        key={c.id}
                                        size="sm"
                                        variant={
                                            c.id === classroom.id
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            router.get(
                                                PromotionDecisionController.index.url(),
                                                { classroom: c.id },
                                            )
                                        }
                                    >
                                        {c.name}
                                    </Button>
                                ))}
                            </div>
                        )}

                        {!roundOpen && (
                            <p className="rounded-md border border-border bg-muted/40 p-3 text-sm text-muted-foreground">
                                Periode keputusan kenaikan kelas belum dibuka
                                admin. Daftar di bawah hanya untuk dilihat.
                            </p>
                        )}
                        {submitted && (
                            <p className="rounded-md border border-border bg-muted/40 p-3 text-sm text-muted-foreground">
                                Keputusan rombel {classroom.name} sudah diajukan
                                dan terkunci. Minta admin membuka kembali bila
                                ada yang perlu diubah.
                            </p>
                        )}
                        {reopenReason !== null && editable && (
                            <p className="rounded-md border border-border bg-tint-amber p-3 text-sm text-tint-amber-foreground">
                                Dibuka kembali oleh admin: {reopenReason}
                            </p>
                        )}

                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium">
                                    Rombel {classroom.name}
                                </span>
                                {counts.map((c) => (
                                    <StatusBadge
                                        key={c.value}
                                        variant={
                                            c.needs_note ? 'warning' : 'success'
                                        }
                                    >
                                        {c.label} {c.count}
                                    </StatusBadge>
                                ))}
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <div className="relative min-w-0 flex-1 sm:w-56 sm:flex-initial">
                                    <Search className="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        placeholder="Cari nama atau NIS..."
                                        aria-label="Cari siswa"
                                        className="pl-8"
                                    />
                                </div>
                                <div
                                    role="group"
                                    aria-label="Filter keputusan"
                                    className="inline-flex rounded-md border border-border bg-card p-0.5 text-xs"
                                >
                                    <button
                                        type="button"
                                        onClick={() => setFilterDecision('all')}
                                        className={cn(
                                            'rounded px-2.5 py-1.5 whitespace-nowrap transition-colors',
                                            filterDecision === 'all'
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-muted',
                                        )}
                                    >
                                        Semua ({roster.length})
                                    </button>
                                    {counts
                                        .filter((c) => c.needs_note)
                                        .map((c) => (
                                            <button
                                                key={c.value}
                                                type="button"
                                                onClick={() =>
                                                    setFilterDecision(c.value)
                                                }
                                                className={cn(
                                                    'rounded px-2.5 py-1.5 whitespace-nowrap transition-colors',
                                                    filterDecision === c.value
                                                        ? 'bg-tint-amber text-tint-amber-foreground'
                                                        : 'text-muted-foreground hover:bg-muted',
                                                )}
                                            >
                                                {c.label} ({c.count})
                                            </button>
                                        ))}
                                </div>
                            </div>
                        </div>

                        {visibleRoster.length === 0 ? (
                            <EmptyState
                                title="Siswa tidak ditemukan"
                                description="Ubah kata kunci pencarian atau pilih filter Semua."
                            />
                        ) : (
                            <>
                                <div className="divide-y divide-border rounded-lg border border-border bg-card shadow-xs md:hidden">
                                    {visibleRoster.map((r) => {
                                        const entry =
                                            form.data.entries[r.student_id];
                                        const errors = form.errors as Record<
                                            string,
                                            string | undefined
                                        >;
                                        const noteRequired = needsNote(
                                            entry.decision,
                                        );
                                        const noteMissing =
                                            noteRequired &&
                                            entry.note.trim() === '';

                                        return (
                                            <div
                                                key={r.student_id}
                                                className={cn(
                                                    'space-y-3 p-3.5',
                                                    noteMissing &&
                                                        'bg-tint-amber/30',
                                                )}
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <div className="min-w-0">
                                                        <div className="font-medium text-foreground">
                                                            <span className="mr-1.5 text-muted-foreground tabular-nums">
                                                                {r.rowNumber}.
                                                            </span>
                                                            {r.name}
                                                        </div>
                                                        <div className="text-xs text-muted-foreground tabular-nums">
                                                            NIS {r.nis}
                                                        </div>
                                                    </div>
                                                </div>

                                                <DecisionRadioGroup
                                                    studentName={r.name}
                                                    value={entry.decision}
                                                    options={decisionOptions}
                                                    editable={editable}
                                                    onChange={(decision) =>
                                                        setEntry(r.student_id, {
                                                            decision,
                                                        })
                                                    }
                                                />

                                                <div className="space-y-1">
                                                    <Input
                                                        value={entry.note}
                                                        disabled={!editable}
                                                        aria-label={`Catatan ${r.name}`}
                                                        className={cn(
                                                            noteMissing &&
                                                                'border-amber-500/70 focus-visible:ring-amber-500/40',
                                                        )}
                                                        placeholder={
                                                            noteRequired
                                                                ? 'Wajib: alasan keputusan'
                                                                : 'Catatan (opsional)'
                                                        }
                                                        onChange={(e) =>
                                                            setEntry(
                                                                r.student_id,
                                                                {
                                                                    note: e
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    {noteMissing && (
                                                        <p className="text-xs text-tint-amber-foreground">
                                                            Wajib diisi sebelum
                                                            diajukan.
                                                        </p>
                                                    )}
                                                    <InputError
                                                        message={
                                                            errors[
                                                                `entries.${r.student_id}.note`
                                                            ]
                                                        }
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="hidden overflow-x-auto rounded-lg border border-border bg-card shadow-xs md:block">
                                    <table className="w-full text-sm">
                                        <thead className="border-b border-border bg-primary/[0.04] text-muted-foreground">
                                            <tr>
                                                <th className="w-12 px-3 py-2 text-center font-medium">
                                                    No.
                                                </th>
                                                <th className="px-3 py-2 text-left font-medium">
                                                    Siswa
                                                </th>
                                                <th className="w-px px-3 py-2 text-center font-medium whitespace-nowrap">
                                                    Keputusan
                                                </th>
                                                <th className="px-3 py-2 text-left font-medium">
                                                    Catatan
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {visibleRoster.map((r) => {
                                                const entry =
                                                    form.data.entries[
                                                        r.student_id
                                                    ];
                                                const errors =
                                                    form.errors as Record<
                                                        string,
                                                        string | undefined
                                                    >;
                                                const noteRequired = needsNote(
                                                    entry.decision,
                                                );
                                                const noteMissing =
                                                    noteRequired &&
                                                    entry.note.trim() === '';

                                                return (
                                                    <tr
                                                        key={r.student_id}
                                                        className={cn(
                                                            noteMissing &&
                                                                'bg-tint-amber/30',
                                                        )}
                                                    >
                                                        <td className="px-3 py-2 text-center text-muted-foreground tabular-nums">
                                                            {r.rowNumber}
                                                        </td>
                                                        <td className="px-3 py-2 text-left">
                                                            <div className="font-medium">
                                                                {r.name}
                                                            </div>
                                                            <div className="text-xs text-muted-foreground tabular-nums">
                                                                NIS {r.nis}
                                                            </div>
                                                        </td>
                                                        <td className="w-px px-3 py-2 text-center whitespace-nowrap">
                                                            <DecisionRadioGroup
                                                                studentName={
                                                                    r.name
                                                                }
                                                                value={
                                                                    entry.decision
                                                                }
                                                                options={
                                                                    decisionOptions
                                                                }
                                                                editable={
                                                                    editable
                                                                }
                                                                onChange={(
                                                                    decision,
                                                                ) =>
                                                                    setEntry(
                                                                        r.student_id,
                                                                        {
                                                                            decision,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <Input
                                                                value={
                                                                    entry.note
                                                                }
                                                                disabled={
                                                                    !editable
                                                                }
                                                                aria-label={`Catatan ${r.name}`}
                                                                className={cn(
                                                                    noteMissing &&
                                                                        'border-amber-500/70 focus-visible:ring-amber-500/40',
                                                                )}
                                                                placeholder={
                                                                    noteRequired
                                                                        ? 'Wajib: alasan keputusan'
                                                                        : 'Opsional'
                                                                }
                                                                onChange={(e) =>
                                                                    setEntry(
                                                                        r.student_id,
                                                                        {
                                                                            note: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                            {noteMissing && (
                                                                <p className="mt-1 text-xs text-tint-amber-foreground">
                                                                    Wajib diisi
                                                                    sebelum
                                                                    diajukan.
                                                                </p>
                                                            )}
                                                            <InputError
                                                                message={
                                                                    errors[
                                                                        `entries.${r.student_id}.note`
                                                                    ]
                                                                }
                                                            />
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </>
                        )}

                        <InputError
                            message={
                                (form.errors as Record<string, string>).entries
                            }
                        />

                        {actionButtons && (
                            <div className="flex justify-end">
                                {actionButtons}
                            </div>
                        )}
                    </>
                )}
            </div>

            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                variant="default"
                title={`Ajukan keputusan rombel ${classroom?.name ?? ''}?`}
                description="Setelah diajukan, keputusan terkunci dan diteruskan ke admin untuk diproses. Perubahan berikutnya hanya bisa setelah admin membuka kembali."
                confirmLabel="Ajukan"
                loading={form.processing}
                onConfirm={() => send(true)}
            />
        </StaffLayout>
    );
}

function DecisionRadioGroup({
    studentName,
    value,
    options,
    editable,
    onChange,
}: {
    studentName: string;
    value: Decision;
    options: { value: Decision; label: string; needs_note: boolean }[];
    editable: boolean;
    onChange: (decision: Decision) => void;
}) {
    return (
        <div
            role="radiogroup"
            aria-label={`Keputusan ${studentName}`}
            className="inline-flex w-full rounded-md border border-border p-0.5 md:w-auto"
        >
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    role="radio"
                    aria-checked={value === o.value}
                    disabled={!editable}
                    onClick={() => onChange(o.value)}
                    className={cn(
                        'flex-1 rounded px-3 py-1.5 text-sm whitespace-nowrap transition-colors disabled:cursor-not-allowed md:flex-initial md:py-1',
                        value === o.value
                            ? o.needs_note
                                ? 'bg-tint-amber text-tint-amber-foreground'
                                : 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted',
                    )}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}
