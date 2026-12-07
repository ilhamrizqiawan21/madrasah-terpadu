import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatRupiah } from '@/lib/format';

export type CorrectionKind =
    | 'void_bill'
    | 'reissue_bill'
    | 'reset_decision'
    | 'archive';

export type ReissuePreview = {
    current_amount: number;
    new_amount: number;
    difference: number;
    due_at: string;
};

export type CorrectionApplicant = {
    id: number;
    name: string;
    registration_number: string;
    can_void_bill: boolean;
    void_bill_blocked_reason: string | null;
    can_reissue_bill: boolean;
    reissue_bill_blocked_reason: string | null;
    reissue_preview: ReissuePreview | null;
    can_reset_decision: boolean;
    reset_decision_blocked_reason: string | null;
    can_archive: boolean;
    archive_blocked_reason: string | null;
};

export type CorrectionTarget = {
    kind: CorrectionKind;
    applicant: CorrectionApplicant;
};

type Props = {
    target: CorrectionTarget | null;
    onClose: () => void;
};

const COPY: Record<
    CorrectionKind,
    {
        title: string;
        submitLabel: string;
        description: (name: string) => string;
    }
> = {
    void_bill: {
        title: 'Batalkan tagihan daftar ulang',
        submitLabel: 'Batalkan tagihan',
        description: (name) =>
            `Tagihan daftar ulang aktif untuk ${name} akan dibatalkan. Order pembayaran yang menunggu ikut dibatalkan; riwayat tagihan dan order tetap tersimpan.`,
    },
    reissue_bill: {
        title: 'Terbitkan ulang tagihan daftar ulang',
        submitLabel: 'Terbitkan ulang',
        description: (name) =>
            `Tagihan daftar ulang aktif untuk ${name} akan dibatalkan dan diterbitkan ulang memakai pengaturan uang pangkal serta SPP gelombang saat ini. Order pembayaran yang menunggu ikut dibatalkan dan tenggat tetap mengikuti tagihan lama.`,
    },
    reset_decision: {
        title: 'Kembalikan keputusan ke Belum dinilai',
        submitLabel: 'Kembalikan keputusan',
        description: (name) =>
            `Keputusan seleksi ${name} akan dikembalikan ke Belum dinilai dan pengumuman di portal pendaftar serta wali disembunyikan.`,
    },
    archive: {
        title: 'Arsipkan pendaftar',
        submitLabel: 'Arsipkan pendaftar',
        description: (name) =>
            `${name} akan diarsipkan dari daftar pendaftar aktif (bukan dihapus permanen). Tagihan daftar ulang aktif dan order pembayaran yang menunggu ikut dibatalkan; riwayat data dan berkas tetap tersimpan.`,
    },
};

export function ApplicantCorrectionDialog({ target, onClose }: Props) {
    const form = useForm<{ reason: string }>({ reason: '' });

    useEffect(() => {
        if (!target) {
            return;
        }
        form.setData('reason', '');
        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [target?.applicant.id, target?.kind]);

    if (!target) {
        return null;
    }

    const { kind, applicant } = target;
    const meta = COPY[kind];
    const preview = kind === 'reissue_bill' ? applicant.reissue_preview : null;

    const submit = (event: FormEvent): void => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => onClose(),
        };

        if (kind === 'void_bill') {
            form.post(
                PpdbController.voidEntranceBill.url(applicant.id),
                options,
            );
            return;
        }
        if (kind === 'reissue_bill') {
            form.post(
                PpdbController.reissueEntranceBill.url(applicant.id),
                options,
            );
            return;
        }
        if (kind === 'reset_decision') {
            form.post(
                PpdbController.resetApplicantDecision.url(applicant.id),
                options,
            );
            return;
        }

        form.delete(PpdbController.destroyApplicant.url(applicant.id), options);
    };

    const formErrors = form.errors as Record<string, string | undefined>;
    const reasonError =
        formErrors.reason ?? formErrors.bill ?? formErrors.applicant;

    return (
        <Dialog open onOpenChange={(isOpen) => !isOpen && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{meta.title}</DialogTitle>
                    <DialogDescription>
                        {applicant.registration_number} · {applicant.name}
                    </DialogDescription>
                </DialogHeader>

                <form noValidate onSubmit={submit} className="space-y-4">
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {meta.description(applicant.name)}
                    </p>

                    {preview ? (
                        <div className="space-y-2 rounded-md border border-border bg-muted/40 p-3 text-sm">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Nominal lama
                                </span>
                                <span className="font-medium tabular-nums">
                                    {formatRupiah(preview.current_amount)}
                                </span>
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Nominal baru
                                </span>
                                <span className="font-medium tabular-nums">
                                    {formatRupiah(preview.new_amount)}
                                </span>
                            </div>
                            <div className="flex items-center justify-between gap-2 border-t border-border pt-2">
                                <span className="text-muted-foreground">
                                    Selisih
                                </span>
                                <span className="font-semibold tabular-nums">
                                    {preview.difference > 0 ? '+' : ''}
                                    {formatRupiah(preview.difference)}
                                </span>
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Tenggat pembayaran
                                </span>
                                <span className="tabular-nums">
                                    {formatDate(preview.due_at)}
                                </span>
                            </div>
                        </div>
                    ) : null}

                    <div className="grid gap-1.5">
                        <Label htmlFor="correction-reason">Alasan</Label>
                        <Textarea
                            id="correction-reason"
                            rows={3}
                            placeholder="Tuliskan alasan perubahan data ini"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                        />
                        <InputError message={reasonError} />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={form.processing}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {meta.submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
