import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, CreditCard, FileCheck2, Upload } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import GuardianPpdbController from '@/actions/App/Http/Controllers/Guardian/PpdbController';
import { StatusBadge } from '@/components/app/status-badge';
import { SelectionSchedule } from '@/components/ppdb/selection-schedule';
import type { SelectionPayload } from '@/components/ppdb/selection-schedule';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatRupiah } from '@/lib/format';

export type GuardianPpdbSlot = {
    key: number;
    label: string;
    required: boolean;
    document_id: number | null;
    status: 'unuploaded' | 'pending' | 'accepted' | 'revision';
    status_label: string;
    original_name: string | null;
    size: number | null;
    review_note: string | null;
    can_upload: boolean;
};

export type GuardianPpdbApplicant = {
    id: number;
    name: string;
    registration_number: string;
    unit: string;
    wave: string;
    form_fee: number;
    paid: boolean;
    gateway_enabled: boolean;
    converted: boolean;
    announced: boolean;
    decision: 'pending' | 'passed' | 'failed' | null;
    decision_label: string | null;
    placement: {
        nis: string;
        classroom: string | null;
        homeroom_teacher: string | null;
        starts_on: string | null;
    } | null;
    staged: boolean;
    requirements_unlocked: boolean;
    slots: GuardianPpdbSlot[];
    current_step: { step: number; title: string; meta: string } | null;
    reregistration_bill: {
        amount: number;
        due_at: string;
        overdue: boolean;
        can_pay: boolean;
        final_deadline_passed: boolean;
    } | null;
    selection: SelectionPayload | null;
};

export function GuardianPpdbCards({
    applicants,
}: {
    applicants: GuardianPpdbApplicant[];
}) {
    const [uploadTarget, setUploadTarget] = useState<{
        applicant: GuardianPpdbApplicant;
        slot: GuardianPpdbSlot;
    } | null>(null);
    const [payingId, setPayingId] = useState<number | null>(null);

    const form = useForm<{ requirement: string; document: File | null }>({
        requirement: '',
        document: null,
    });

    // Server bisa menolak dengan kunci selain `document` (requirement/requirements/applicant);
    // tampilkan semuanya agar unggahan tidak gagal tanpa pesan.
    const uploadErrors = form.errors as Record<string, string | undefined>;
    const uploadError =
        uploadErrors.document ??
        uploadErrors.requirement ??
        uploadErrors.requirements ??
        uploadErrors.applicant;

    if (applicants.length === 0) {
        return null;
    }

    const openUpload = (
        applicant: GuardianPpdbApplicant,
        slot: GuardianPpdbSlot,
    ): void => {
        form.reset();
        form.clearErrors();
        form.setData('requirement', slot.label);
        setUploadTarget({ applicant, slot });
    };

    const submitUpload = (e: FormEvent): void => {
        e.preventDefault();
        if (!uploadTarget) {
            return;
        }
        form.post(
            GuardianPpdbController.uploadDocument.url(
                uploadTarget.applicant.id,
            ),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        `${uploadTarget.slot.label} untuk ${uploadTarget.applicant.name} terkirim.`,
                    );
                    setUploadTarget(null);
                },
            },
        );
    };

    return (
        <div className="space-y-3">
            {applicants.map((applicant) => {
                const actionSlots = applicant.slots.filter(
                    (s) => s.can_upload && s.status !== 'accepted',
                );

                return (
                    <section
                        key={applicant.id}
                        className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-xs"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="text-xs font-medium text-primary">
                                    Pendaftaran PPDB
                                </p>
                                <h2 className="truncate text-base font-semibold">
                                    {applicant.name}
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    {applicant.registration_number} ·{' '}
                                    {applicant.unit} · {applicant.wave}
                                </p>
                            </div>
                            <StatusBadge
                                variant={
                                    applicant.converted
                                        ? 'success'
                                        : applicant.paid ||
                                            applicant.form_fee === 0
                                          ? 'default'
                                          : 'attention'
                                }
                            >
                                {applicant.converted
                                    ? 'Sudah jadi siswa'
                                    : applicant.paid || applicant.form_fee === 0
                                      ? 'Formulir lunas'
                                      : 'Belum bayar'}
                            </StatusBadge>
                        </div>

                        {applicant.converted && applicant.placement ? (
                            <div className="rounded-lg border border-border bg-muted/40 p-3 text-xs">
                                <p className="font-semibold text-foreground">
                                    Penempatan rombel:{' '}
                                    {applicant.placement.classroom ??
                                        'Menunggu penempatan rombel'}
                                </p>
                                <p className="mt-0.5 text-muted-foreground">
                                    NIS {applicant.placement.nis}
                                    {applicant.placement.starts_on
                                        ? ` · Mulai belajar ${formatDate(applicant.placement.starts_on)}`
                                        : ''}
                                </p>
                            </div>
                        ) : null}

                        {applicant.announced && applicant.decision_label ? (
                            <div className="flex items-center justify-between rounded-lg border border-border px-3 py-2 text-xs">
                                <span className="text-muted-foreground">
                                    Hasil seleksi
                                </span>
                                <StatusBadge
                                    variant={
                                        applicant.decision === 'passed'
                                            ? 'success'
                                            : 'muted'
                                    }
                                >
                                    {applicant.decision_label}
                                </StatusBadge>
                            </div>
                        ) : null}

                        {applicant.current_step ? (
                            <div className="rounded-lg border border-border bg-muted/40 p-3">
                                <p className="text-xs text-muted-foreground">
                                    Tahap sekarang
                                </p>
                                <p className="text-sm font-semibold">
                                    {applicant.current_step.title}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {applicant.current_step.meta}
                                </p>
                            </div>
                        ) : null}

                        {applicant.reregistration_bill ? (
                            <div className="space-y-2 rounded-lg border border-accent-attention/60 bg-accent-attention/10 p-3">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold">
                                            Daftar ulang
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {applicant.reregistration_bill
                                                .overdue
                                                ? 'Lewat tenggat'
                                                : `Batas bayar ${formatDate(applicant.reregistration_bill.due_at)}`}
                                        </p>
                                    </div>
                                    <span className="shrink-0 text-sm font-semibold tabular-nums">
                                        {formatRupiah(
                                            applicant.reregistration_bill
                                                .amount,
                                        )}
                                    </span>
                                </div>
                                {applicant.reregistration_bill.can_pay ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="w-full"
                                        disabled={payingId === applicant.id}
                                        onClick={() => {
                                            setPayingId(applicant.id);
                                            router.post(
                                                GuardianPpdbController.payEntranceFee.url(
                                                    applicant.id,
                                                ),
                                                {},
                                                {
                                                    onFinish: () =>
                                                        setPayingId(null),
                                                },
                                            );
                                        }}
                                    >
                                        {payingId === applicant.id ? (
                                            <Spinner />
                                        ) : (
                                            <CreditCard className="size-4" />
                                        )}
                                        Bayar daftar ulang
                                    </Button>
                                ) : (
                                    <p className="text-xs text-muted-foreground">
                                        {applicant.reregistration_bill
                                            .final_deadline_passed
                                            ? 'Batas akhir daftar ulang telah lewat.'
                                            : 'Bayar di kasir sekolah dengan menyebut nomor pendaftaran.'}
                                    </p>
                                )}
                            </div>
                        ) : null}

                        {!applicant.paid &&
                        applicant.form_fee > 0 &&
                        applicant.gateway_enabled ? (
                            <Button
                                type="button"
                                size="sm"
                                className="w-full"
                                disabled={payingId === applicant.id}
                                onClick={() => {
                                    setPayingId(applicant.id);
                                    router.post(
                                        GuardianPpdbController.pay.url(
                                            applicant.id,
                                        ),
                                        {},
                                        {
                                            onFinish: () => setPayingId(null),
                                        },
                                    );
                                }}
                            >
                                {payingId === applicant.id ? (
                                    <Spinner />
                                ) : (
                                    <CreditCard className="size-4" />
                                )}
                                Bayar biaya formulir (
                                {formatRupiah(applicant.form_fee)})
                            </Button>
                        ) : null}

                        {applicant.selection &&
                        !applicant.selection.finished &&
                        !applicant.converted ? (
                            <div className="border-t border-border pt-3">
                                <SelectionSchedule
                                    variant="inset"
                                    selection={applicant.selection}
                                    bookUrl={GuardianPpdbController.bookSession.url(
                                        applicant.id,
                                    )}
                                    billingHref="/wali/tagihan"
                                />
                            </div>
                        ) : null}

                        {applicant.staged &&
                        applicant.requirements_unlocked &&
                        !applicant.converted ? (
                            <div className="flex items-start justify-between gap-3 rounded-lg border border-primary/30 bg-primary/5 p-3">
                                <div className="flex min-w-0 items-start gap-2">
                                    <FileCheck2 className="mt-0.5 size-4 shrink-0 text-primary" />
                                    <div className="min-w-0 text-xs">
                                        <p className="font-semibold text-foreground">
                                            Tahap persyaratan terbuka
                                        </p>
                                        <p className="text-muted-foreground">
                                            Isi data dan unggah berkas untuk
                                            diverifikasi panitia.
                                        </p>
                                    </div>
                                </div>
                                <Button asChild size="sm" className="shrink-0">
                                    <Link
                                        href={GuardianPpdbController.requirements.url(
                                            applicant.id,
                                        )}
                                    >
                                        Lengkapi
                                    </Link>
                                </Button>
                            </div>
                        ) : null}

                        {actionSlots.length > 0 ? (
                            <div className="space-y-2 border-t border-border pt-2.5">
                                <p className="text-xs font-semibold">
                                    Berkas persyaratan
                                </p>
                                <ul className="divide-y divide-border rounded-lg border border-border">
                                    {actionSlots.map((slot) => (
                                        <li
                                            key={slot.key}
                                            className="flex items-start justify-between gap-2 px-3 py-2 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium">
                                                    {slot.label}
                                                    {slot.required ? ' *' : ''}
                                                </p>
                                                {slot.status === 'revision' &&
                                                slot.review_note ? (
                                                    <p className="text-destructive">
                                                        Perlu diperbaiki:{' '}
                                                        {slot.review_note}
                                                    </p>
                                                ) : (
                                                    <p className="text-muted-foreground">
                                                        {slot.status_label}
                                                    </p>
                                                )}
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={
                                                    slot.status === 'revision'
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    openUpload(applicant, slot)
                                                }
                                            >
                                                <Upload className="size-3.5" />
                                                {slot.document_id !== null
                                                    ? 'Ganti'
                                                    : 'Unggah'}
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : null}

                        {!applicant.converted ? (
                            <div className="-mx-4 -mb-4 border-t border-border">
                                <Link
                                    href="/wali/tagihan"
                                    className="flex items-center justify-between rounded-b-xl px-4 py-3 text-sm font-medium text-primary hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                                >
                                    Lihat tagihan pendaftaran
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </Link>
                            </div>
                        ) : null}
                    </section>
                );
            })}

            <Dialog
                open={uploadTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setUploadTarget(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Unggah berkas · {uploadTarget?.applicant.name}
                        </DialogTitle>
                        <DialogDescription>
                            {uploadTarget?.slot.label}. Format PDF, JPG, atau
                            PNG maksimal 5 MB.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitUpload} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="guardian-ppdb-doc">
                                Pilih berkas
                            </Label>
                            <Input
                                id="guardian-ppdb-doc"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                onChange={(e) =>
                                    form.setData(
                                        'document',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                            {uploadError ? (
                                <p
                                    role="alert"
                                    className="text-xs text-destructive"
                                >
                                    {uploadError}
                                </p>
                            ) : null}
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setUploadTarget(null)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    form.data.document === null
                                }
                            >
                                {form.processing ? <Spinner /> : null}
                                Kirim berkas
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
