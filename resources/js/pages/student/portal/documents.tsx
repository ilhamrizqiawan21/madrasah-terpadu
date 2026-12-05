import { Head, Link, useForm } from '@inertiajs/react';
import { ExternalLink, Upload } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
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
    StagedRequirements,
    formatFileSize,
} from '@/components/ppdb/staged-requirements';
import type { RequirementsSummary } from '@/components/ppdb/staged-requirements';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { PortalApplicantHeader } from '@/layouts/student-portal-layout';
import StudentPortalLayout from '@/layouts/student-portal-layout';
import { formatDate } from '@/lib/format';

type DocumentSlot = {
    key: number;
    label: string;
    required: boolean;
    document_id: number | null;
    status: 'unuploaded' | 'pending' | 'accepted' | 'revision';
    status_label: string;
    original_name: string | null;
    size: number | null;
    review_note: string | null;
    updated_at: string | null;
    can_upload: boolean;
};

type Props = {
    applicant: PortalApplicantHeader;
    verificationDeadline: string | null;
    slots: DocumentSlot[];
    requirementsSummary?: RequirementsSummary | null;
};

function badgeVariant(
    status: DocumentSlot['status'],
): 'success' | 'attention' | 'destructive' | 'muted' {
    if (status === 'accepted') {
        return 'success';
    }
    if (status === 'revision') {
        return 'destructive';
    }
    if (status === 'pending') {
        return 'attention';
    }

    return 'muted';
}

export default function StudentPortalDocuments({
    applicant,
    verificationDeadline,
    slots,
    requirementsSummary = null,
}: Props) {
    const [activeSlot, setActiveSlot] = useState<DocumentSlot | null>(null);
    const form = useForm<{
        requirement: string;
        document: File | null;
    }>({
        requirement: '',
        document: null,
    });

    const isStaged = requirementsSummary?.flow === 'staged';
    const acceptedCount = slots.filter((s) => s.status === 'accepted').length;

    const openUpload = (
        slot: DocumentSlot,
        requirementValue?: string,
    ): void => {
        form.reset();
        form.clearErrors();
        form.setData('requirement', requirementValue ?? slot.label);
        setActiveSlot(slot);
    };

    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.post(PpdbPortalController.uploadDocument.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    `${form.data.requirement} terkirim. Panitia akan memeriksanya.`,
                );
                setActiveSlot(null);
            },
        });
    };

    return (
        <StudentPortalLayout applicant={applicant} title="Persyaratan">
            <Head title="Berkas Persyaratan" />

            <div className="space-y-4">
                {isStaged && requirementsSummary ? (
                    <StagedRequirements
                        summary={requirementsSummary}
                        converted={applicant.converted}
                        answersUrl={PpdbPortalController.storeAnswers.url()}
                        uploadUrl={PpdbPortalController.uploadDocument.url()}
                        downloadUrl={(id) =>
                            PpdbPortalController.downloadDocument.url(id)
                        }
                        lockedAction={
                            <Button asChild size="sm">
                                <Link href={PpdbPortalController.billing.url()}>
                                    Buka menu Tagihan
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <>
                        <p className="text-sm text-muted-foreground">
                            {verificationDeadline
                                ? `Batas unggah: ${formatDate(verificationDeadline)} · `
                                : ''}
                            {acceptedCount} dari {slots.length} diterima
                        </p>

                        {slots.length === 0 ? (
                            <EmptyState
                                title="Tidak ada persyaratan berkas unggah"
                                description="Gelombang ini tidak mewajibkan unggah berkas secara daring."
                            />
                        ) : (
                            <div className="divide-y divide-border rounded-lg border border-border bg-card shadow-xs">
                                {slots.map((slot) => (
                                    <div
                                        key={slot.key}
                                        className="flex items-start justify-between gap-3 p-3.5"
                                    >
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <p className="text-sm font-medium">
                                                {slot.label}
                                                {slot.required ? (
                                                    <span className="text-destructive">
                                                        {' '}
                                                        *
                                                    </span>
                                                ) : null}
                                            </p>

                                            {slot.original_name ? (
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {slot.original_name}
                                                    {slot.size
                                                        ? ` · ${formatFileSize(slot.size)}`
                                                        : ''}
                                                </p>
                                            ) : (
                                                <p className="text-xs text-muted-foreground">
                                                    {slot.required
                                                        ? 'Wajib diunggah'
                                                        : 'Boleh menyusul'}
                                                </p>
                                            )}

                                            {slot.status === 'revision' &&
                                            slot.review_note ? (
                                                <p className="text-xs font-medium text-destructive">
                                                    Perlu diperbaiki:{' '}
                                                    {slot.review_note}
                                                </p>
                                            ) : null}

                                            <div className="flex flex-wrap items-center gap-2 pt-0.5">
                                                <StatusBadge
                                                    variant={badgeVariant(
                                                        slot.status,
                                                    )}
                                                >
                                                    {slot.status_label}
                                                </StatusBadge>
                                                {slot.document_id !== null ? (
                                                    <a
                                                        href={PpdbPortalController.downloadDocument.url(
                                                            slot.document_id,
                                                        )}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                                    >
                                                        Lihat
                                                        <ExternalLink className="size-3" />
                                                    </a>
                                                ) : null}
                                            </div>
                                        </div>

                                        {slot.can_upload ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={
                                                    slot.status === 'revision'
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() => openUpload(slot)}
                                                className="shrink-0"
                                            >
                                                <Upload className="size-3.5" />
                                                {slot.document_id !== null
                                                    ? 'Ganti'
                                                    : 'Unggah'}
                                            </Button>
                                        ) : null}
                                    </div>
                                ))}
                            </div>
                        )}
                    </>
                )}
            </div>

            <Dialog
                open={activeSlot !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setActiveSlot(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {activeSlot?.document_id !== null
                                ? 'Ganti berkas'
                                : 'Unggah berkas'}
                        </DialogTitle>
                        <DialogDescription>
                            {activeSlot?.label}. Format PDF, JPG, atau PNG,
                            ukuran maksimal 5 MB.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="ppdb-document-file">
                                Pilih berkas
                            </Label>
                            <Input
                                id="ppdb-document-file"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                onChange={(e) =>
                                    form.setData(
                                        'document',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                            {form.errors.document ? (
                                <p className="text-xs text-destructive">
                                    {form.errors.document}
                                </p>
                            ) : null}
                            {form.errors.requirement ? (
                                <p className="text-xs text-destructive">
                                    {form.errors.requirement}
                                </p>
                            ) : null}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setActiveSlot(null)}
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
        </StudentPortalLayout>
    );
}

StudentPortalDocuments.layout = (page: ReactNode) => page;
