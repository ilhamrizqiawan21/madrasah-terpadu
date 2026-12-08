import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect } from 'react';
import { FormDialog } from '@/components/app/form-dialog';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type RfidRegisterDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    holderName: string;
    holderMeta?: string | null;
    hasActiveRfid: boolean;
    submitUrl: string;
    descriptionSuffix?: string;
};

/**
 * Dialog pendaftaran kartu RFID untuk siswa maupun pegawai (ADR-072).
 * Kolom input langsung fokus agar pembaca RFID USB otomatis mengisi lalu mengirim form.
 */
export function RfidRegisterDialog({
    open,
    onOpenChange,
    holderName,
    holderMeta,
    hasActiveRfid,
    submitUrl,
    descriptionSuffix,
}: RfidRegisterDialogProps) {
    const form = useForm({ uid: '' });

    useEffect(() => {
        if (open) {
            form.clearErrors();
            form.setData('uid', '');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, submitUrl]);

    const handleSubmit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!submitUrl) {
            return;
        }

        form.post(submitUrl, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const identity = holderMeta ? `${holderName} (${holderMeta})` : holderName;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={hasActiveRfid ? 'Ganti Kartu RFID' : 'Daftarkan Kartu RFID'}
            description={`${identity}. Tempelkan kartu pada alat pembaca untuk menyimpan otomatis. Kartu lama (jika ada) otomatis dinonaktifkan.${descriptionSuffix ? ` ${descriptionSuffix}` : ''}`}
            submitLabel="Simpan kartu"
            onSubmit={handleSubmit}
            processing={form.processing}
        >
            <div className="grid gap-2">
                <Label htmlFor="rfid-card-input">
                    Tempelkan kartu pada alat pembaca
                </Label>
                <Input
                    id="rfid-card-input"
                    value={form.data.uid}
                    onChange={(e) => form.setData('uid', e.target.value)}
                    placeholder="Menunggu kartu ditempel..."
                    autoComplete="off"
                    autoFocus
                    required
                    aria-invalid={Boolean(form.errors.uid)}
                />
                <p className="text-xs text-muted-foreground">
                    Jika alat pembaca tidak tersedia, ketik nomor kartu secara
                    manual lalu tekan Simpan.
                </p>
                <InputError message={form.errors.uid} />
            </div>
        </FormDialog>
    );
}
