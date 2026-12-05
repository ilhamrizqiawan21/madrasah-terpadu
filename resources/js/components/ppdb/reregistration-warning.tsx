export function PpdbReregistrationWarning({
    finalDeadlinePassed,
}: {
    finalDeadlinePassed: boolean;
}) {
    return (
        <p className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-foreground">
            {finalDeadlinePassed
                ? 'Batas akhir daftar ulang telah lewat.'
                : 'Masa tenggat pembayaran Anda telah lewat. Anda masih dapat melakukan pembayaran, namun penetapan kursi bergantung pada sisa kuota penerimaan. Jika kuota terpenuhi oleh pendaftar lain yang membayar lebih dulu, maka status kelulusan Anda otomatis gugur.'}
        </p>
    );
}
