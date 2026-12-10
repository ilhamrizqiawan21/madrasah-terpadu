import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { FormDialog } from '@/components/app/form-dialog';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import type { Term } from '@/components/report/report-shared';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type SheetReport = {
    name: string;
    kind: string;
    rows: number;
    filled: number;
    unmatched: number;
    action: string;
};
type Preview = {
    saved: number;
    created: number;
    sheets: SheetReport[];
    errors: string[];
    warnings: string[];
};

/**
 * Impor nilai dari berkas template RDM yang sudah diisi (ADR-080): periksa dulu (tanpa menyimpan),
 * lihat ringkasan per sheet, lalu simpan.
 */
export function RdmImportDialog({
    open,
    onOpenChange,
    uploadUrl,
    term,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    uploadUrl: string;
    term: Term;
}) {
    const form = useForm<{
        term: Term;
        file: File | null;
        commit: boolean;
    }>({ term, file: null, commit: false });
    const [preview, setPreview] = useState<Preview | null>(null);

    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.rdm_preview as Preview | undefined;

                if (data) {
                    setPreview(data);
                }
            }),
        [],
    );

    const close = (next: boolean): void => {
        if (!next) {
            form.reset();
            form.clearErrors();
            setPreview(null);
        }

        onOpenChange(next);
    };

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        const commit = preview !== null;
        form.transform((data) => ({ ...data, term, commit }));
        form.post(uploadUrl, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (commit) {
                    close(false);
                }
            },
        });
    };

    const fileErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('file'))
        .map(([, message]) => message);

    return (
        <FormDialog
            open={open}
            onOpenChange={close}
            title="Impor nilai dari RDM"
            description="Unggah template nilai RDM (Template Nilai Sumatif / Template STS, SAS) yang sudah diisi. Siswa dicocokkan lewat NISN; nilai kosong tidak menghapus nilai yang sudah ada."
            onSubmit={submit}
            processing={form.processing}
            submitLabel={
                preview === null ? 'Periksa berkas' : 'Simpan nilai ke rapor'
            }
            contentClassName="sm:max-w-2xl"
        >
            <div className="space-y-2">
                <Label htmlFor="rdm-file">Berkas Excel RDM (.xlsx)</Label>
                <Input
                    id="rdm-file"
                    type="file"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    onChange={(e) => {
                        form.setData('file', e.target.files?.[0] ?? null);
                        setPreview(null);
                    }}
                />
                {fileErrors.map((message) => (
                    <InputError key={message} message={message} />
                ))}
            </div>

            {preview !== null && (
                <div className="space-y-3 text-sm">
                    <p>
                        <b>{preview.saved}</b> nilai siap disimpan
                        {preview.created > 0 &&
                            `, ${preview.created} SUM baru akan dibuat`}
                        . Belum ada yang tersimpan sampai Anda menekan{' '}
                        <b>Simpan nilai ke rapor</b>.
                    </p>
                    <ul className="divide-y rounded-lg border">
                        {preview.sheets.map((s) => (
                            <li
                                key={s.name}
                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                            >
                                <span className="font-medium">{s.name}</span>
                                <span className="text-muted-foreground">
                                    {s.filled} nilai dari {s.rows} baris ·{' '}
                                    {s.action}
                                </span>
                                {s.unmatched > 0 && (
                                    <StatusBadge variant="attention">
                                        {s.unmatched} baris tidak cocok
                                    </StatusBadge>
                                )}
                            </li>
                        ))}
                    </ul>
                    {preview.warnings.map((w) => (
                        <p key={w} className="text-warning-foreground">
                            {w}
                        </p>
                    ))}
                    {preview.errors.length > 0 && (
                        <details className="text-muted-foreground">
                            <summary className="cursor-pointer">
                                {preview.errors.length} baris dilewati
                            </summary>
                            <ul className="mt-1 list-disc space-y-0.5 pl-5">
                                {preview.errors.slice(0, 15).map((e) => (
                                    <li key={e}>{e}</li>
                                ))}
                            </ul>
                        </details>
                    )}
                </div>
            )}
        </FormDialog>
    );
}
