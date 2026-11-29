import { router } from '@inertiajs/react';
import { useState } from 'react';
import PromotionDecisionController from '@/actions/App/Http/Controllers/Admin/PromotionDecisionController';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type PromotionSummaryRow = {
    classroom_id: number;
    classroom: string;
    homeroom: string | null;
    final_grade: boolean;
    students: number;
    submitted: boolean;
    submitted_at: string | null;
    counts: Record<'promote' | 'retain' | 'graduate' | 'not_graduate', number>;
    notes: { name: string; decision: string; note: string }[];
};

type Props = {
    open: boolean;
    yearId: number | null;
    canManage: boolean;
    rows: PromotionSummaryRow[];
};

/** U-15: rekap keputusan wali kelas per rombel untuk admin (aksi) dan kepala unit (tinjau). */
export function PromotionDecisionSummary({
    open,
    yearId,
    canManage,
    rows,
}: Props) {
    const [reopening, setReopening] = useState<number | null>(null);
    const [reason, setReason] = useState('');
    const submitted = rows.filter((r) => r.submitted).length;

    if (!open) {
        return (
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4">
                <div>
                    <p className="font-medium">
                        Keputusan wali kelas belum dibuka
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Setelah dibuka, setiap wali kelas memutuskan naik atau
                        tinggal kelas (lulus atau tidak lulus untuk tingkat
                        akhir) siswa di rombelnya.
                    </p>
                </div>
                {canManage && yearId !== null && (
                    <Button
                        onClick={() =>
                            router.post(
                                PromotionDecisionController.open.url(),
                                { academic_year_id: yearId },
                                { preserveScroll: true },
                            )
                        }
                    >
                        Buka keputusan kenaikan
                    </Button>
                )}
            </div>
        );
    }

    return (
        <section className="space-y-3 rounded-lg border border-border bg-card p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="font-medium">Keputusan wali kelas</h2>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {submitted} dari {rows.length} rombel sudah diajukan
                </p>
            </div>
            <ul className="divide-y divide-border">
                {rows.map((r) => (
                    <li key={r.classroom_id} className="space-y-2 py-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span className="font-medium">
                                    {r.classroom}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {' '}
                                    · {r.homeroom ??
                                        'Belum ada wali kelas'} ·{' '}
                                    {r.students} siswa
                                </span>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {r.submitted ? (
                                    <StatusBadge variant="success">
                                        Diajukan
                                    </StatusBadge>
                                ) : (
                                    <StatusBadge variant="warning">
                                        Belum diajukan
                                    </StatusBadge>
                                )}
                                {canManage && r.submitted && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            setReopening(r.classroom_id);
                                            setReason('');
                                        }}
                                    >
                                        Buka kembali
                                    </Button>
                                )}
                            </div>
                        </div>
                        {r.submitted && (
                            <p className="text-sm text-muted-foreground tabular-nums">
                                {r.final_grade
                                    ? `Lulus ${r.counts.graduate} · Tidak lulus ${r.counts.not_graduate}`
                                    : `Naik ${r.counts.promote} · Tinggal kelas ${r.counts.retain}`}
                            </p>
                        )}
                        {r.submitted && r.notes.length > 0 && (
                            <ul className="space-y-1 text-sm">
                                {r.notes.map((n) => (
                                    <li key={n.name}>
                                        <span className="font-medium">
                                            {n.name}
                                        </span>{' '}
                                        ({n.decision}): {n.note}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {reopening === r.classroom_id && (
                            <form
                                className="flex flex-wrap gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.post(
                                        PromotionDecisionController.reopen.url(
                                            r.classroom_id,
                                        ),
                                        { reason },
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => setReopening(null),
                                        },
                                    );
                                }}
                            >
                                <Input
                                    className="min-w-60 flex-1"
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                    placeholder="Alasan dibuka kembali, mis. salah pilih siswa"
                                    aria-label="Alasan dibuka kembali"
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={reason.trim() === ''}
                                >
                                    Kirim ke wali kelas
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setReopening(null)}
                                >
                                    Batal
                                </Button>
                            </form>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
