import { Link } from '@inertiajs/react';
import { Eye, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

type RowActionsProps = {
    viewHref?: string;
    onView?: () => void;
    onEdit?: () => void;
    onDelete?: () => void;
    deleteTitle?: string;
    deleteDescription?: string;
    deleting?: boolean;
    /**
     * Bila diisi, tombol Hapus tetap tampil tetapi nonaktif, dengan alasan ini
     * di tooltip dan label pembaca layar (mis. data sudah dipakai).
     */
    deleteDisabledReason?: string | null;
    itemName?: string;
    /** Aksi icon-only tambahan (dengan tooltip), ditempatkan sebelum Hapus. */
    children?: ReactNode;
};

export function RowActions({
    viewHref,
    onView,
    onEdit,
    onDelete,
    deleteTitle = 'Hapus data?',
    deleteDescription,
    deleting = false,
    deleteDisabledReason,
    itemName,
    children,
}: RowActionsProps) {
    // Nama item membuat tombol ikon di tiap baris bisa dibedakan oleh pembaca layar.
    const labelFor = (action: string): string =>
        itemName ? `${action} ${itemName}` : action;

    const [confirmOpen, setConfirmOpen] = useState(false);

    const resolvedDeleteDescription =
        deleteDescription ??
        (itemName
            ? `Data "${itemName}" akan dihapus dan tindakan ini tidak dapat dibatalkan.`
            : 'Data yang dihapus tidak dapat dikembalikan.');

    return (
        <>
            <div className="inline-flex items-center justify-center gap-1">
                {viewHref && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                asChild
                                aria-label={labelFor('Lihat')}
                            >
                                <Link href={viewHref}>
                                    <Eye
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Link>
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Lihat</TooltipContent>
                    </Tooltip>
                )}

                {!viewHref && onView && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={onView}
                                aria-label={labelFor('Lihat')}
                            >
                                <Eye className="size-4" strokeWidth={1.75} />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Lihat</TooltipContent>
                    </Tooltip>
                )}

                {onEdit && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={onEdit}
                                aria-label={labelFor('Ubah')}
                            >
                                <Pencil className="size-4" strokeWidth={1.75} />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Ubah</TooltipContent>
                    </Tooltip>
                )}

                {children}

                {onDelete && deleteDisabledReason && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            {/* span: tombol disabled tidak memicu tooltip */}
                            <span
                                tabIndex={0}
                                aria-label={`${labelFor('Hapus')}: ${deleteDisabledReason}`}
                                className="inline-flex rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled
                                    tabIndex={-1}
                                    aria-hidden="true"
                                    className="pointer-events-none text-muted-foreground"
                                >
                                    <Trash2
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent className="max-w-60">
                            {deleteDisabledReason}
                        </TooltipContent>
                    </Tooltip>
                )}

                {onDelete && !deleteDisabledReason && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={() => setConfirmOpen(true)}
                                aria-label={labelFor('Hapus')}
                                className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                            >
                                <Trash2 className="size-4" strokeWidth={1.75} />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Hapus</TooltipContent>
                    </Tooltip>
                )}
            </div>

            {onDelete && !deleteDisabledReason && (
                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={deleteTitle}
                    description={resolvedDeleteDescription}
                    confirmLabel="Hapus"
                    variant="destructive"
                    loading={deleting}
                    onConfirm={() => {
                        onDelete();
                        setConfirmOpen(false);
                    }}
                />
            )}
        </>
    );
}
