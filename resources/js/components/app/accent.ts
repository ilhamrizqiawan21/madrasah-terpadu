/**
 * Warna aksen (ADR-032): identitas visual kartu/modul, bukan status. Urutan tetap sama dengan
 * palet grafik `--chart-1..6`, jadi kartu dan grafik yang membicarakan hal yang sama berwarna sama.
 */
export type Accent =
    | 'teal'
    | 'orange'
    | 'blue'
    | 'amber'
    | 'magenta'
    | 'violet';

export const ACCENTS: Accent[] = [
    'teal',
    'orange',
    'blue',
    'amber',
    'magenta',
    'violet',
];

/** Kelas statis agar Tailwind ikut memindai semuanya. */
export const accentClass: Record<
    Accent,
    { chip: string; text: string; bar: string; fill: string }
> = {
    teal: {
        chip: 'bg-tint-teal text-tint-teal-foreground',
        text: 'text-tint-teal-foreground',
        bar: 'bg-chart-1',
        fill: 'fill-chart-1',
    },
    orange: {
        chip: 'bg-tint-orange text-tint-orange-foreground',
        text: 'text-tint-orange-foreground',
        bar: 'bg-chart-2',
        fill: 'fill-chart-2',
    },
    blue: {
        chip: 'bg-tint-blue text-tint-blue-foreground',
        text: 'text-tint-blue-foreground',
        bar: 'bg-chart-3',
        fill: 'fill-chart-3',
    },
    amber: {
        chip: 'bg-tint-amber text-tint-amber-foreground',
        text: 'text-tint-amber-foreground',
        bar: 'bg-chart-4',
        fill: 'fill-chart-4',
    },
    magenta: {
        chip: 'bg-tint-magenta text-tint-magenta-foreground',
        text: 'text-tint-magenta-foreground',
        bar: 'bg-chart-5',
        fill: 'fill-chart-5',
    },
    violet: {
        chip: 'bg-tint-violet text-tint-violet-foreground',
        text: 'text-tint-violet-foreground',
        bar: 'bg-chart-6',
        fill: 'fill-chart-6',
    },
};
