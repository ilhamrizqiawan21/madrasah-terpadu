import { Head, router, useForm } from '@inertiajs/react';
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

                        <div className="overflow-x-auto rounded-lg border border-border bg-card shadow-xs">
                            <table className="w-full text-sm">
                                <thead className="border-b border-border bg-primary/[0.04] text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 text-center font-medium">
                                            Siswa
                                        </th>
                                        <th className="px-3 py-2 text-center font-medium">
                                            Keputusan
                                        </th>
                                        <th className="px-3 py-2 text-center font-medium">
                                            Catatan
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {roster.map((r) => {
                                        const entry =
                                            form.data.entries[r.student_id];
                                        const errors = form.errors as Record<
                                            string,
                                            string | undefined
                                        >;

                                        return (
                                            <tr key={r.student_id}>
                                                <td className="px-3 py-2 text-left">
                                                    <div className="font-medium">
                                                        {r.name}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground tabular-nums">
                                                        NIS {r.nis}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2 text-center">
                                                    <div
                                                        role="radiogroup"
                                                        aria-label={`Keputusan ${r.name}`}
                                                        className="inline-flex rounded-md border border-border p-0.5"
                                                    >
                                                        {decisionOptions.map(
                                                            (o) => (
                                                                <button
                                                                    key={
                                                                        o.value
                                                                    }
                                                                    type="button"
                                                                    role="radio"
                                                                    aria-checked={
                                                                        entry.decision ===
                                                                        o.value
                                                                    }
                                                                    disabled={
                                                                        !editable
                                                                    }
                                                                    onClick={() =>
                                                                        setEntry(
                                                                            r.student_id,
                                                                            {
                                                                                decision:
                                                                                    o.value,
                                                                            },
                                                                        )
                                                                    }
                                                                    className={cn(
                                                                        'rounded px-3 py-1 text-sm transition-colors disabled:cursor-not-allowed',
                                                                        entry.decision ===
                                                                            o.value
                                                                            ? o.needs_note
                                                                                ? 'bg-tint-amber text-tint-amber-foreground'
                                                                                : 'bg-primary text-primary-foreground'
                                                                            : 'text-muted-foreground hover:bg-muted',
                                                                    )}
                                                                >
                                                                    {o.label}
                                                                </button>
                                                            ),
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Input
                                                        value={entry.note}
                                                        disabled={!editable}
                                                        aria-label={`Catatan ${r.name}`}
                                                        placeholder={
                                                            needsNote(
                                                                entry.decision,
                                                            )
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

                        <InputError
                            message={
                                (form.errors as Record<string, string>).entries
                            }
                        />

                        {editable && (
                            <div className="flex flex-wrap justify-end gap-2">
                                <Button
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={() => send(false)}
                                >
                                    Simpan draf
                                </Button>
                                <Button
                                    disabled={form.processing || missingNotes}
                                    onClick={() => setConfirming(true)}
                                >
                                    Ajukan keputusan
                                </Button>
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
