import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InvoiceAdjustmentController from '@/actions/App/Http/Controllers/Admin/InvoiceAdjustmentController';
import { MoneyText } from '@/components/app/money-text';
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';

export type InvoiceDialogTarget = {
    id: number;
    description: string;
    studentName: string;
    amount: number;
    deleteReason?: string | null;
};

type InvoiceDeleteDialogProps = {
    mode: 'delete' | 'restore';
    target: InvoiceDialogTarget | null;
    onClose: () => void;
};

export function InvoiceDeleteDialog({
    mode,
    target,
    onClose,
}: InvoiceDeleteDialogProps) {
    const form = useForm({
        reason: '',
    });

    function handleOpenChange(open: boolean) {
        if (!open && !form.processing) {
            form.reset();
            form.clearErrors();
            onClose();
        }
    }

    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (!target) {
            return;
        }

        if (mode === 'delete') {
            form.delete(InvoiceAdjustmentController.destroy.url(target.id), {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    onClose();
                },
            });

            return;
        }

        form.post(InvoiceAdjustmentController.restore.url(target.id), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    }

    const isDelete = mode === 'delete';
    const formErrors = form.errors as { reason?: string; invoice?: string };

    return (
        <Dialog open={target !== null} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[92vh] max-w-[calc(100%-1.5rem)] overflow-y-auto sm:max-w-lg">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {isDelete
                                ? 'Hapus tagihan ke Tempat Sampah'
                                : 'Pulihkan tagihan'}
                        </DialogTitle>
                        <DialogDescription>
                            {target
                                ? `${target.description} · ${target.studentName}`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>

                    {target && (
                        <div className="space-y-3 text-sm">
                            <div className="rounded-lg border border-border bg-muted/40 p-3">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-muted-foreground">
                                        Nominal tagihan
                                    </span>
                                    <MoneyText
                                        amount={target.amount}
                                        className="font-semibold"
                                    />
                                </div>
                                {isDelete ? (
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        Tagihan akan dipindahkan ke Tempat
                                        Sampah sehingga periode bulan ini dapat
                                        diterbitkan ulang. Anda tetap dapat
                                        memulihkannya selama periode ini belum
                                        diterbitkan ulang.
                                    </p>
                                ) : (
                                    <div className="mt-2 space-y-1 text-xs text-muted-foreground">
                                        {target.deleteReason && (
                                            <p>
                                                Alasan hapus sebelumnya:{' '}
                                                <span className="text-foreground">
                                                    {target.deleteReason}
                                                </span>
                                            </p>
                                        )}
                                        <p>
                                            Tagihan akan kembali aktif di daftar
                                            tagihan dan kartu SPP siswa.
                                        </p>
                                    </div>
                                )}
                            </div>

                            {formErrors.invoice && (
                                <p
                                    role="alert"
                                    className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                                >
                                    {formErrors.invoice}
                                </p>
                            )}

                            <div className="space-y-1.5">
                                <Label htmlFor="invoice-trash-reason">
                                    {isDelete
                                        ? 'Alasan penghapusan'
                                        : 'Catatan pemulihan (opsional)'}
                                </Label>
                                <Textarea
                                    id="invoice-trash-reason"
                                    value={form.data.reason}
                                    onChange={(e) =>
                                        form.setData('reason', e.target.value)
                                    }
                                    placeholder={
                                        isDelete
                                            ? 'Contoh: Nominal SPP salah, akan diterbitkan ulang dengan tarif baru'
                                            : 'Contoh: Salah hapus, tagihan masih digunakan'
                                    }
                                    rows={3}
                                    required={isDelete}
                                    className="bg-card"
                                />
                                <InputError message={formErrors.reason} />
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => handleOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            variant={isDelete ? 'destructive' : 'default'}
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner className="size-4" />}
                            {isDelete
                                ? 'Hapus ke Tempat Sampah'
                                : 'Pulihkan tagihan'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
