/** Angka ringkas untuk sumbu grafik: 1.250.000 → "1,3 jt", 350.000 → "350 rb". */
export function compactRupiah(value: number): string {
    const abs = Math.abs(value);
    const sign = value < 0 ? '−' : '';
    const fmt = (n: number) =>
        n.toLocaleString('id-ID', { maximumFractionDigits: n < 10 ? 1 : 0 });
    if (abs >= 1_000_000_000) {
        return `${sign}${fmt(abs / 1_000_000_000)} M`;
    }
    if (abs >= 1_000_000) {
        return `${sign}${fmt(abs / 1_000_000)} jt`;
    }
    if (abs >= 1_000) {
        return `${sign}${fmt(abs / 1_000)} rb`;
    }

    return `${sign}${abs.toLocaleString('id-ID')}`;
}

/** Batas atas sumbu yang bulat (1, 2, 2,5, 5 × 10^n) dan 4 garis bantu. */
export function niceTicks(max: number, count = 4): number[] {
    if (max <= 0) {
        return [0];
    }
    const raw = max / count;
    const pow = 10 ** Math.floor(Math.log10(raw));
    const step =
        [1, 2, 2.5, 5, 10].map((m) => m * pow).find((s) => s >= raw) ??
        10 * pow;

    return Array.from({ length: count + 1 }, (_, i) => i * step);
}
