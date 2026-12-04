import { Head, Link, useForm } from '@inertiajs/react';
import { ExternalLink, Lock, Save, Upload } from 'lucide-react';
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

type StructuredTextItem = {
    key: string;
    label: string;
    required: boolean;
    help_text: string | null;
    value: string | null;
    updated_at: string | null;
};

type StructuredFileItem = {
    key: string;
    label: string;
    required: boolean;
    help_text: string | null;
    document: {
        id: number;
        original_name: string;
        size: number;
        status: 'pending' | 'accepted' | 'revision';
        status_label: string;
        review_note: string | null;
        reviewed_at: string | null;
    } | null;
};

type LegacyDocItem = {
    id: number;
    requirement: string | null;
    original_name: string;
    size: number;
    status: 'pending' | 'accepted' | 'revision';
    status_label: string;
    review_note: string | null;
    reviewed_at: string | null;
};

type RequirementsSummary = {
    flow: string;
    unlocked: boolean;
    lock_reason: string | null;
    version: number;
    deadline: string | null;
    deadline_passed: boolean;
    text_items: StructuredTextItem[];
    file_items: StructuredFileItem[];
    legacy_documents: LegacyDocItem[];
    ready_for_conversion: boolean;
    missing_reasons: string[];
};

type Props = {
    applicant: PortalApplicantHeader;
    verificationDeadline: string | null;
    slots: DocumentSlot[];
    requirementsSummary?: RequirementsSummary | null;
};

function formatFileSize(bytes: number | null): string {
    if (bytes === null || bytes <= 0) {
        return '';
    }
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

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
    const initialAnswers: Record<string, string> = {};
    for (const item of requirementsSummary?.text_items ?? []) {
        initialAnswers[item.key] = item.value ?? '';
    }
    const answersForm = useForm<{ answers: Record<string, string> }>({
        answers: initialAnswers,
    });

    const submitAnswers = (e: FormEvent): void => {
        e.preventDefault();
        answersForm.post(PpdbPortalController.storeAnswers.url(), {
            preserveScroll: true,
            onSuccess: () => toast.success('Isian persyaratan tersimpan.'),
        });
    };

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
        <StudentPortalLayout applicant={applicant} title="Berkas persyaratan">
            <Head title="Berkas Persyaratan" />

            <div className="space-y-4">
                {isStaged && requirementsSummary ? (
                    !requirementsSummary.unlocked ? (
                        <section
                            aria-label="Tahap persyaratan terkunci"
                            className="rounded-lg border border-border bg-card p-5 text-center shadow-xs"
                        >
                            <Lock className="mx-auto mb-2 size-6 text-muted-foreground" />
                            <h2 className="text-sm font-semibold">
                                Tahap persyaratan belum terbuka
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {requirementsSummary.lock_reason ??
                                    'Lunasi uang pangkal terlebih dahulu untuk mengisi data dan mengunggah berkas.'}
                            </p>
                            <Button asChild size="sm" className="mt-4">
                                <Link href={PpdbPortalController.billing.url()}>
                                    Buka menu Tagihan
                                </Link>
                            </Button>
                        </section>
                    ) : (
                        <>
                            {requirementsSummary.deadline ? (
                                <p className="text-sm text-muted-foreground">
                                    Batas melengkapi persyaratan:{' '}
                                    {formatDate(requirementsSummary.deadline)}
                                    {requirementsSummary.deadline_passed
                                        ? ' (sudah lewat)'
                                        : ''}
                                </p>
                            ) : null}

                            {requirementsSummary.text_items.length > 0 ? (
                                <form
                                    onSubmit={submitAnswers}
                                    className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs"
                                >
                                    <h2 className="text-sm font-semibold">
                                        Isian data persyaratan
                                    </h2>
                                    {requirementsSummary.text_items.map(
                                        (item) => (
                                            <div
                                                key={item.key}
                                                className="space-y-1"
                                            >
                                                <Label
                                                    htmlFor={`ans-${item.key}`}
                                                >
                                                    {item.label}
                                                    {item.required ? (
                                                        <span className="text-destructive">
                                                            {' '}
                                                            *
                                                        </span>
                                                    ) : null}
                                                </Label>
                                                <Input
                                                    id={`ans-${item.key}`}
                                                    value={
                                                        answersForm.data
                                                            .answers[
                                                            item.key
                                                        ] ?? ''
                                                    }
                                                    disabled={
                                                        applicant.converted ||
                                                        requirementsSummary.deadline_passed
                                                    }
                                                    onChange={(e) =>
                                                        answersForm.setData(
                                                            'answers',
                                                            {
                                                                ...answersForm
                                                                    .data
                                                                    .answers,
                                                                [item.key]:
                                                                    e.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                />
                                                {item.help_text ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        {item.help_text}
                                                    </p>
                                                ) : null}
                                            </div>
                                        ),
                                    )}
                                    {!applicant.converted &&
                                    !requirementsSummary.deadline_passed ? (
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={answersForm.processing}
                                        >
                                            {answersForm.processing ? (
                                                <Spinner />
                                            ) : (
                                                <Save className="size-3.5" />
                                            )}
                                            Simpan isian
                                        </Button>
                                    ) : null}
                                </form>
                            ) : null}

                            <section className="rounded-lg border border-border bg-card shadow-xs">
                                <div className="border-b border-border px-4 py-3">
                                    <h2 className="text-sm font-semibold">
                                        Unggah berkas persyaratan
                                    </h2>
                                </div>
                                {requirementsSummary.file_items.length === 0 ? (
                                    <p className="p-4 text-xs text-muted-foreground">
                                        Tidak ada berkas unggah yang disyaratkan
                                        pada gelombang ini.
                                    </p>
                                ) : (
                                    <div className="divide-y divide-border">
                                        {requirementsSummary.file_items.map(
                                            (item, idx) => {
                                                const doc = item.document;
                                                const st: DocumentSlot['status'] =
                                                    doc
                                                        ? doc.status
                                                        : 'unuploaded';
                                                const canUp =
                                                    !applicant.converted &&
                                                    !requirementsSummary.deadline_passed &&
                                                    st !== 'accepted';
                                                return (
                                                    <div
                                                        key={item.key}
                                                        className="flex items-start justify-between gap-3 p-3.5"
                                                    >
                                                        <div className="min-w-0 flex-1 space-y-1">
                                                            <p className="text-sm font-medium">
                                                                {item.label}
                                                                {item.required ? (
                                                                    <span className="text-destructive">
                                                                        {' '}
                                                                        *
                                                                    </span>
                                                                ) : null}
                                                            </p>
                                                            {doc ? (
                                                                <p className="text-xs text-muted-foreground">
                                                                    {
                                                                        doc.original_name
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {formatFileSize(
                                                                        doc.size,
                                                                    )}
                                                                </p>
                                                            ) : item.help_text ? (
                                                                <p className="text-xs text-muted-foreground">
                                                                    {
                                                                        item.help_text
                                                                    }
                                                                </p>
                                                            ) : null}
                                                            {doc?.review_note ? (
                                                                <p className="text-xs text-destructive">
                                                                    Catatan:{' '}
                                                                    {
                                                                        doc.review_note
                                                                    }
                                                                </p>
                                                            ) : null}
                                                        </div>
                                                        <div className="flex shrink-0 flex-col items-end gap-1.5">
                                                            <StatusBadge
                                                                variant={badgeVariant(
                                                                    st,
                                                                )}
                                                            >
                                                                {doc
                                                                    ? doc.status_label
                                                                    : 'Belum diunggah'}
                                                            </StatusBadge>
                                                            <div className="flex items-center gap-1.5">
                                                                {doc ? (
                                                                    <Button
                                                                        asChild
                                                                        size="sm"
                                                                        variant="outline"
                                                                    >
                                                                        <a
                                                                            href={PpdbPortalController.downloadDocument.url(
                                                                                doc.id,
                                                                            )}
                                                                            target="_blank"
                                                                            rel="noreferrer"
                                                                        >
                                                                            <ExternalLink className="size-3.5" />
                                                                            Lihat
                                                                        </a>
                                                                    </Button>
                                                                ) : null}
                                                                {canUp ? (
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant={
                                                                            st ===
                                                                            'revision'
                                                                                ? 'default'
                                                                                : 'outline'
                                                                        }
                                                                        onClick={() =>
                                                                            openUpload(
                                                                                {
                                                                                    key: idx,
                                                                                    label: item.label,
                                                                                    required:
                                                                                        item.required,
                                                                                    document_id:
                                                                                        doc?.id ??
                                                                                        null,
                                                                                    status: st,
                                                                                    status_label:
                                                                                        doc?.status_label ??
                                                                                        'Belum diunggah',
                                                                                    original_name:
                                                                                        doc?.original_name ??
                                                                                        null,
                                                                                    size:
                                                                                        doc?.size ??
                                                                                        null,
                                                                                    review_note:
                                                                                        doc?.review_note ??
                                                                                        null,
                                                                                    updated_at:
                                                                                        null,
                                                                                    can_upload:
                                                                                        canUp,
                                                                                },
                                                                                item.key,
                                                                            )
                                                                        }
                                                                    >
                                                                        <Upload className="size-3.5" />
                                                                        {doc
                                                                            ? 'Ganti'
                                                                            : 'Unggah'}
                                                                    </Button>
                                                                ) : null}
                                                            </div>
                                                        </div>
                                                    </div>
                                                );
                                            },
                                        )}
                                    </div>
                                )}
                            </section>

                            {requirementsSummary.legacy_documents.length > 0 ? (
                                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                                    <h3 className="mb-2 text-xs font-semibold text-muted-foreground">
                                        Berkas lama tersimpan
                                    </h3>
                                    <ul className="divide-y divide-border text-xs">
                                        {requirementsSummary.legacy_documents.map(
                                            (d) => (
                                                <li
                                                    key={d.id}
                                                    className="flex items-center justify-between gap-2 py-2"
                                                >
                                                    <span className="truncate">
                                                        {d.requirement ??
                                                            d.original_name}{' '}
                                                        ({d.original_name})
                                                    </span>
                                                    <a
                                                        href={PpdbPortalController.downloadDocument.url(
                                                            d.id,
                                                        )}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="text-primary underline"
                                                    >
                                                        Lihat
                                                    </a>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </section>
                            ) : null}
                        </>
                    )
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
