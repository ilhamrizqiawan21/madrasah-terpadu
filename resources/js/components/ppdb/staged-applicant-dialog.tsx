import { router, useForm } from '@inertiajs/react';
import { CalendarClock, Lock, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import PpdbRequirementController from '@/actions/App/Http/Controllers/Admin/PpdbRequirementController';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import { StatusBadge } from '@/components/app/status-badge';
import { RequirementFields } from '@/components/ppdb/requirement-fields';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

export type StagedApplicantItem = {
    id: number;
    ppdb_wave_id: number;
    registration_number: string;
    name: string;
    wave: string;
    status: string;
    flow?: string;
    selection_session_id?: number | null;
    selection_session_label?: string | null;
    decision: string;
    selection_attendance?: string;
    selection_attendance_label?: string;
    disqualified_at?: string | null;
    disqualification_reason?: string | null;
    entrance_bill_paid?: boolean;
    requirements_summary?: {
        unlocked: boolean;
        lock_reason: string | null;
        version: number;
        text_items: {
            key: string;
            label: string;
            required: boolean;
            value: string | null;
            suggested: string | null;
        }[];
        ready_for_conversion: boolean;
        missing_reasons: string[];
    } | null;
};

type Props = {
    applicant: StagedApplicantItem | null;
    sessions: { value: string; label: string }[];
    onClose: () => void;
};

export function StagedApplicantDialog({ applicant, sessions, onClose }: Props) {
    const [attending, setAttending] = useState(false);
    const rescheduleForm = useForm({
        selection_session_id: '',
        reason: '',
    });
    const answersForm = useForm<{ answers: Record<string, string> }>({
        answers: {},
    });

    useEffect(() => {
        if (!applicant) {
            return;
        }
        rescheduleForm.setData({
            selection_session_id: applicant.selection_session_id
                ? String(applicant.selection_session_id)
                : '',
            reason: '',
        });
        rescheduleForm.clearErrors();
        const map: Record<string, string> = {};
        for (const item of applicant.requirements_summary?.text_items ?? []) {
            map[item.key] = item.value ?? item.suggested ?? '';
        }
        answersForm.setData('answers', map);
        answersForm.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [applicant?.id]);

    if (!applicant) {
        return null;
    }

    const markAttendance = (attendance: 'present' | 'absent'): void => {
        setAttending(true);
        router.post(
            PpdbSelectionSessionController.recordAttendance.url(applicant.id),
            { attendance },
            {
                preserveScroll: true,
                onFinish: () => setAttending(false),
            },
        );
    };

    const submitReschedule = (e: FormEvent): void => {
        e.preventDefault();
        rescheduleForm.post(
            PpdbSelectionSessionController.reschedule.url(applicant.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    rescheduleForm.setData('reason', '');
                },
            },
        );
    };

    const submitAnswers = (e: FormEvent): void => {
        e.preventDefault();
        answersForm.post(
            PpdbRequirementController.storeAnswers.url(applicant.id),
            {
                preserveScroll: true,
            },
        );
    };

    const req = applicant.requirements_summary;
    const undecided = applicant.decision === 'pending';

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-x-hidden overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{applicant.name}</DialogTitle>
                    <DialogDescription>
                        {applicant.registration_number} · {applicant.wave}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-5">
                    {applicant.disqualified_at ? (
                        <div className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-xs text-destructive">
                            <strong>Gugur:</strong>{' '}
                            {applicant.disqualification_reason ??
                                'Tidak memilih sesi sampai batas waktu.'}
                        </div>
                    ) : (
                        <section className="space-y-3 rounded-lg border border-border p-3.5">
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="flex items-center gap-1.5 text-sm font-semibold">
                                    <CalendarClock className="size-4 text-primary" />
                                    Jadwal tes
                                </h3>
                                <StatusBadge
                                    variant={
                                        applicant.selection_attendance ===
                                        'present'
                                            ? 'success'
                                            : applicant.selection_attendance ===
                                                'absent'
                                              ? 'attention'
                                              : 'muted'
                                    }
                                >
                                    {applicant.selection_attendance_label ??
                                        'Terjadwal'}
                                </StatusBadge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Jadwal:{' '}
                                <span className="font-medium text-foreground">
                                    {applicant.selection_session_label ??
                                        'Belum memilih'}
                                </span>
                            </p>
                            {applicant.selection_session_id && undecided ? (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        disabled={attending}
                                        onClick={() =>
                                            markAttendance('present')
                                        }
                                    >
                                        Tandai hadir
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={attending}
                                        onClick={() => markAttendance('absent')}
                                    >
                                        Tandai tidak hadir
                                    </Button>
                                </div>
                            ) : null}

                            {undecided && applicant.selection_session_id ? (
                                <form
                                    onSubmit={submitReschedule}
                                    className="space-y-2.5 border-t border-border pt-3"
                                >
                                    <p className="text-xs font-medium">
                                        Pindah ke jadwal lain
                                    </p>
                                    <Select
                                        value={
                                            rescheduleForm.data
                                                .selection_session_id ||
                                            undefined
                                        }
                                        onValueChange={(v) =>
                                            rescheduleForm.setData(
                                                'selection_session_id',
                                                v,
                                            )
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Pilih jadwal" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {sessions.map((s) => (
                                                <SelectItem
                                                    key={s.value}
                                                    value={s.value}
                                                >
                                                    {s.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={
                                            rescheduleForm.errors
                                                .selection_session_id
                                        }
                                    />
                                    <Textarea
                                        aria-label="Alasan pindah jadwal"
                                        placeholder="Alasan pindah (wajib)"
                                        value={rescheduleForm.data.reason}
                                        onChange={(e) =>
                                            rescheduleForm.setData(
                                                'reason',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={500}
                                    />
                                    <InputError
                                        message={rescheduleForm.errors.reason}
                                    />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        disabled={rescheduleForm.processing}
                                    >
                                        Pindahkan
                                    </Button>
                                </form>
                            ) : null}
                        </section>
                    )}

                    {req ? (
                        <section className="space-y-3 rounded-lg border border-border p-3.5">
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="text-sm font-semibold">
                                    Isian data
                                </h3>
                                <StatusBadge
                                    variant={req.unlocked ? 'success' : 'muted'}
                                >
                                    {req.unlocked ? 'Terbuka' : 'Terkunci'}
                                </StatusBadge>
                            </div>
                            {!req.unlocked ? (
                                <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                    <Lock className="size-3.5 shrink-0" />
                                    {req.lock_reason ??
                                        'Terkunci sebelum uang pangkal lunas.'}
                                </p>
                            ) : req.text_items.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    Gelombang ini tidak meminta isian data.
                                </p>
                            ) : (
                                <form
                                    onSubmit={submitAnswers}
                                    className="space-y-2.5"
                                >
                                    <RequirementFields
                                        idPrefix="adm-ans"
                                        items={req.text_items}
                                        answers={answersForm.data.answers}
                                        disabled={
                                            applicant.status === 'converted'
                                        }
                                        onChange={(answers) =>
                                            answersForm.setData(
                                                'answers',
                                                answers,
                                            )
                                        }
                                    />
                                    {applicant.status !== 'converted' ? (
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={answersForm.processing}
                                        >
                                            <Save className="size-3.5" />
                                            Simpan isian
                                        </Button>
                                    ) : null}
                                </form>
                            )}
                        </section>
                    ) : null}
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
