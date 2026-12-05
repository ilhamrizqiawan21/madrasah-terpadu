import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { FormDialog } from '@/components/app/form-dialog';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/**
 * Arsipkan data dengan alasan (ADR-061). Data tidak hilang: tetap bisa dibuka lewat saringan
 * "Arsip" beserta alasan, pengarsip, dan waktunya.
 */
export function ArchiveDialog({
    url,
    title,
    description,
    onClose,
}: {
    url: string | null;
    title: string;
    description: string;
    onClose: () => void;
}) {
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    const close = (): void => {
        setReason('');
        setError(undefined);
        onClose();
    };
    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!url) return;
        router.delete(url, {
            data: { reason },
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errors) => setError(errors.reason),
            onSuccess: close,
        });
    };

    return (
        <FormDialog
            open={url !== null}
            onOpenChange={(open) => !open && close()}
            title={title}
            description={description}
            onSubmit={submit}
            processing={processing}
            submitLabel="Arsipkan"
        >
            <div className="space-y-2">
                <Label htmlFor="archive-reason">Alasan</Label>
                <Textarea
                    id="archive-reason"
                    value={reason}
                    maxLength={500}
                    rows={3}
                    placeholder="Mis. salah input, data ganda"
                    onChange={(e) => setReason(e.target.value)}
                />
                <InputError message={error} />
            </div>
        </FormDialog>
    );
}
