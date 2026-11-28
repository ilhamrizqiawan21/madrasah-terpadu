import { Printer } from 'lucide-react';
import CashBookController from '@/actions/App/Http/Controllers/Admin/Accounting/CashBookController';
import { Button } from '@/components/ui/button';

/** Tombol cetak Bukti Kas Masuk/Keluar untuk satu entri Buku Kas Umum. */
export function VoucherLink({
    entryId,
    label = 'Cetak bukti kas',
}: {
    entryId: number;
    label?: string;
}) {
    return (
        <Button size="icon" variant="ghost" asChild aria-label={label}>
            <a
                href={CashBookController.voucher.url(entryId)}
                target="_blank"
                rel="noreferrer"
                title={label}
            >
                <Printer className="size-4" />
            </a>
        </Button>
    );
}
