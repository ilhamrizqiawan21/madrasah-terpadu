import { useForm } from '@inertiajs/react';
import { ExternalLink, Lock, Save, Upload } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { StatusBadge } from '@/components/app/status-badge';
import { RequirementFields } from '@/components/ppdb/requirement-fields';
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
import { formatDate } from '@/lib/format';

type DocStatus = 'pending' | 'accepted' | 'revision';

export type StructuredTextItem = {
    key: string;
    label: string;
    required: boolean;
    help_text: string | null;
    value: string | null;
    suggested: string | null;
    updated_at: string | null;
};

export type StructuredFileItem = {
    key: string;
    label: string;
    required: boolean;
    help_text: string | null;
    document: {
        id: number;
        original_name: string;
        size: number;
        status: DocStatus;
        status_label: string;
        review_note: string | null;
        reviewed_at: string | null;
    } | null;
};

export type LegacyDocItem = {
    id: number;
    requirement: string | null;
    original_name: string;
    size: number;
    status: DocStatus;
    status_label: string;
    review_note: string | null;
    reviewed_at: string | null;
};

/** Payload `PpdbRequirementService::summaryForApplicant`. */
export type RequirementsSummary = {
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

export function formatFileSize(bytes: number | null): string {
    if (bytes === null || bytes <= 0) {
        return '';
    }
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function statusVariant(
    status: DocStatus | 'unuploaded',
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

/**
 * Tahap persyaratan PPDB bertahap: isian data lalu unggah berkas. Dipakai portal
 * pendaftar dan portal wali; server (`PpdbRequirementService`) penjaga aturannya.
 */
export function StagedRequirements({
    summary,
    converted,
    answersUrl,
    uploadUrl,
    downloadUrl,
    lockedAction,
}: {
    summary: RequirementsSummary;
    converted: boolean;
    answersUrl: string;
    uploadUrl: string;
    downloadUrl: (documentId: number) => string;
    /** Aksi saat terkunci, mis. tautan ke Tagihan. */
    lockedAction?: ReactNode;
}) {
    const [activeItem, setActiveItem] = useState<StructuredFileItem | null>(
        null,
    );
    const uploadForm = useForm<{ requirement: string; document: File | null }>({
        requirement: '',
        document: null,
    });

    const initialAnswers: Record<string, string> = {};
    for (const item of summary.text_items) {
        initialAnswers[item.key] = item.value ?? item.suggested ?? '';
    }
    const answersForm = useForm<{ answers: Record<string, string> }>({
        answers: initialAnswers,
    });

    const readOnly = converted || summary.deadline_passed;
    const answersErrors = answersForm.errors as Record<
        string,
        string | undefined
    >;
    const answersError =
        answersErrors.answers ??
        answersErrors.requirements ??
        Object.entries(answersErrors).find(([k]) =>
            k.startsWith('answers.'),
        )?.[1];
    const uploadErrors = uploadForm.errors as Record<
        string,
        string | undefined
    >;
    const uploadError =
        uploadErrors.document ??
        uploadErrors.requirement ??
        uploadErrors.requirements ??
        uploadErrors.applicant;

    const submitAnswers = (e: FormEvent): void => {
        e.preventDefault();
        answersForm.post(answersUrl, {
            preserveScroll: true,
            onSuccess: () => toast.success('Isian persyaratan tersimpan.'),
        });
    };

    const openUpload = (item: StructuredFileItem): void => {
        uploadForm.reset();
        uploadForm.clearErrors();
        uploadForm.setData('requirement', item.key);
        setActiveItem(item);
    };

    const submitUpload = (e: FormEvent): void => {
        e.preventDefault();
        const label = activeItem?.label ?? 'Berkas';
        uploadForm.post(uploadUrl, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`${label} terkirim. Panitia akan memeriksanya.`);
                setActiveItem(null);
            },
        });
    };

    if (!summary.unlocked) {
        return (
            <section
                aria-label="Tahap persyaratan terkunci"
                className="rounded-lg border border-border bg-card p-5 text-center shadow-xs"
            >
                <Lock className="mx-auto mb-2 size-6 text-muted-foreground" />
                <h2 className="text-sm font-semibold">
                    Tahap persyaratan belum terbuka
                </h2>
                <p className="mt-1 text-xs text-muted-foreground">
                    {summary.lock_reason ??
                        'Lunasi uang pangkal terlebih dahulu untuk mengisi data dan mengunggah berkas.'}
                </p>
                {lockedAction ? (
                    <div className="mt-4">{lockedAction}</div>
                ) : null}
            </section>
        );
    }

    return (
        <div className="space-y-4">
            {summary.deadline ? (
                <p className="text-sm text-muted-foreground">
                    Batas melengkapi persyaratan: {formatDate(summary.deadline)}
                    {summary.deadline_passed ? ' (sudah lewat)' : ''}
                </p>
            ) : null}

            {summary.text_items.length > 0 ? (
                <form
                    onSubmit={submitAnswers}
                    className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs"
                >
                    <h2 className="text-sm font-semibold">1. Isi data</h2>
                    <p className="text-sm text-muted-foreground">
                        {summary.text_items.some((i) => i.value !== null)
                            ? 'Periksa kembali, lalu simpan bila ada perubahan.'
                            : 'Sebagian sudah terisi dari formulir pendaftaran. Periksa, lengkapi, lalu simpan.'}
                    </p>
                    <RequirementFields
                        idPrefix="ans"
                        items={summary.text_items}
                        answers={answersForm.data.answers}
                        disabled={readOnly}
                        onChange={(answers) =>
                            answersForm.setData('answers', answers)
                        }
                    />
                    {answersError ? (
                        <p role="alert" className="text-xs text-destructive">
                            {answersError}
                        </p>
                    ) : null}
                    {!readOnly ? (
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
                            Simpan data
                        </Button>
                    ) : null}
                </form>
            ) : null}

            <section className="rounded-lg border border-border bg-card shadow-xs">
                <div className="border-b border-border px-4 py-3">
                    <h2 className="text-sm font-semibold">
                        {summary.text_items.length > 0 ? '2. ' : ''}Unggah
                        berkas
                    </h2>
                </div>
                {summary.file_items.length === 0 ? (
                    <p className="p-4 text-xs text-muted-foreground">
                        Tidak ada berkas unggah yang disyaratkan pada gelombang
                        ini.
                    </p>
                ) : (
                    <ul className="divide-y divide-border">
                        {summary.file_items.map((item) => {
                            const doc = item.document;
                            const status = doc ? doc.status : 'unuploaded';
                            const canUpload =
                                !readOnly && status !== 'accepted';

                            return (
                                <li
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
                                            <p className="truncate text-xs text-muted-foreground">
                                                {doc.original_name} ·{' '}
                                                {formatFileSize(doc.size)}
                                            </p>
                                        ) : item.help_text ? (
                                            <p className="text-xs text-muted-foreground">
                                                {item.help_text}
                                            </p>
                                        ) : null}
                                        {doc?.review_note ? (
                                            <p className="text-xs text-destructive">
                                                Catatan: {doc.review_note}
                                            </p>
                                        ) : null}
                                    </div>
                                    <div className="flex shrink-0 flex-col items-end gap-1.5">
                                        <StatusBadge
                                            variant={statusVariant(status)}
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
                                                        href={downloadUrl(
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
                                            {canUpload ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        status === 'revision'
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    onClick={() =>
                                                        openUpload(item)
                                                    }
                                                >
                                                    <Upload className="size-3.5" />
                                                    {doc ? 'Ganti' : 'Unggah'}
                                                </Button>
                                            ) : null}
                                        </div>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>

            {summary.legacy_documents.length > 0 ? (
                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    <h3 className="mb-2 text-xs font-semibold text-muted-foreground">
                        Berkas lama tersimpan
                    </h3>
                    <ul className="divide-y divide-border text-xs">
                        {summary.legacy_documents.map((d) => (
                            <li
                                key={d.id}
                                className="flex items-center justify-between gap-2 py-2"
                            >
                                <span className="truncate">
                                    {d.requirement ?? d.original_name} (
                                    {d.original_name})
                                </span>
                                <a
                                    href={downloadUrl(d.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-primary underline"
                                >
                                    Lihat
                                </a>
                            </li>
                        ))}
                    </ul>
                </section>
            ) : null}

            <Dialog
                open={activeItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setActiveItem(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {activeItem?.document
                                ? 'Ganti berkas'
                                : 'Unggah berkas'}
                        </DialogTitle>
                        <DialogDescription>
                            {activeItem?.label}. Format PDF, JPG, atau PNG,
                            ukuran maksimal 5 MB.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitUpload} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="ppdb-staged-file">
                                Pilih berkas
                            </Label>
                            <Input
                                id="ppdb-staged-file"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                onChange={(e) =>
                                    uploadForm.setData(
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
                                onClick={() => setActiveItem(null)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    uploadForm.processing ||
                                    uploadForm.data.document === null
                                }
                            >
                                {uploadForm.processing ? <Spinner /> : null}
                                Kirim berkas
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
