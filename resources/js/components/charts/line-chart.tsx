import { useRef, useState } from 'react';
import type { Accent } from '@/components/app/accent';
import { compactRupiah, niceTicks } from '@/components/charts/format';
import { formatDate, formatRupiah } from '@/lib/format';

const STROKE: Record<Accent, string> = {
    teal: 'var(--chart-1)',
    orange: 'var(--chart-2)',
    blue: 'var(--chart-3)',
    amber: 'var(--chart-4)',
    magenta: 'var(--chart-5)',
    violet: 'var(--chart-6)',
};

export type LinePoint = { date: string; value: number };

/**
 * Garis tren satu seri (mis. saldo kas harian) dengan garis bidik + tooltip yang mengikuti
 * tanggal terdekat. Garis 2 px, isian area 10%, titik akhir diberi label.
 */
export function LineChart({
    points,
    accent = 'blue',
    height = 200,
    ariaLabel,
    valueLabel = 'Saldo',
    format = 'money',
}: {
    points: LinePoint[];
    accent?: Accent;
    height?: number;
    ariaLabel: string;
    valueLabel?: string;
    /** `percent`: sumbu tetap 0–100% (mis. tingkat kehadiran). */
    format?: 'money' | 'percent';
}) {
    const ref = useRef<SVGSVGElement>(null);
    const [active, setActive] = useState<number | null>(null);
    if (points.length < 2) {
        return (
            <p className="text-sm text-muted-foreground">
                Belum cukup data untuk grafik.
            </p>
        );
    }
    const W = 600;
    const H = height;
    const pad = { l: 48, r: 12, t: 10, b: 22 };
    const values = points.map((p) => p.value);
    const minV = Math.min(0, ...values);
    const percent = format === 'percent';
    const ticks = niceTicks(percent ? 100 : Math.max(...values, 0) - minV);
    const fmtAxis = (v: number) => (percent ? `${v}%` : compactRupiah(v));
    const fmtValue = (v: number) => (percent ? `${v}%` : formatRupiah(v));
    const span = ticks[ticks.length - 1] || 1;
    const x = (i: number) =>
        pad.l + (i / (points.length - 1)) * (W - pad.l - pad.r);
    const y = (v: number) =>
        pad.t + (1 - (v - minV) / span) * (H - pad.t - pad.b);
    const path = points
        .map((p, i) => `${i === 0 ? 'M' : 'L'}${x(i)},${y(p.value)}`)
        .join(' ');
    const area = `${path} L${x(points.length - 1)},${y(minV)} L${x(0)},${y(minV)} Z`;
    const stroke = STROKE[accent];
    const last = points[points.length - 1];

    const onMove = (e: React.PointerEvent<SVGSVGElement>) => {
        const box = ref.current?.getBoundingClientRect();
        if (!box) {
            return;
        }
        const rel = ((e.clientX - box.left) / box.width) * W;
        const i = Math.round(
            ((rel - pad.l) / (W - pad.l - pad.r)) * (points.length - 1),
        );
        setActive(Math.max(0, Math.min(points.length - 1, i)));
    };

    return (
        <div className="relative">
            <svg
                ref={ref}
                viewBox={`0 0 ${W} ${H}`}
                className="h-auto w-full touch-none overflow-visible"
                role="img"
                aria-label={ariaLabel}
                onPointerMove={onMove}
                onPointerLeave={() => setActive(null)}
            >
                {ticks.map((t) => (
                    <g key={t}>
                        <line
                            x1={pad.l}
                            x2={W - pad.r}
                            y1={y(t + minV)}
                            y2={y(t + minV)}
                            stroke="var(--border)"
                            strokeWidth={1}
                        />
                        <text
                            x={pad.l - 6}
                            y={y(t + minV) + 3}
                            textAnchor="end"
                            fontSize={10}
                            fill="var(--muted-foreground)"
                        >
                            {fmtAxis(t + minV)}
                        </text>
                    </g>
                ))}
                <path d={area} fill={stroke} fillOpacity={0.1} />
                <path
                    d={path}
                    fill="none"
                    stroke={stroke}
                    strokeWidth={2}
                    strokeLinejoin="round"
                    strokeLinecap="round"
                />
                <circle
                    cx={x(points.length - 1)}
                    cy={y(last.value)}
                    r={4}
                    fill={stroke}
                    stroke="var(--card)"
                    strokeWidth={2}
                />
                {[0, points.length - 1].map((i) => (
                    <text
                        key={i}
                        x={x(i)}
                        y={H - 6}
                        textAnchor={i === 0 ? 'start' : 'end'}
                        fontSize={10}
                        fill="var(--muted-foreground)"
                    >
                        {formatDate(points[i].date)}
                    </text>
                ))}
                {active !== null && (
                    <g>
                        <line
                            x1={x(active)}
                            x2={x(active)}
                            y1={pad.t}
                            y2={H - pad.b}
                            stroke="var(--muted-foreground)"
                            strokeWidth={1}
                        />
                        <circle
                            cx={x(active)}
                            cy={y(points[active].value)}
                            r={4}
                            fill={stroke}
                            stroke="var(--card)"
                            strokeWidth={2}
                        />
                    </g>
                )}
            </svg>
            {active !== null && (
                <div
                    role="status"
                    className="pointer-events-none absolute top-0 rounded-lg border border-border bg-popover px-3 py-2 text-xs shadow-md"
                    style={{
                        left: `${(x(active) / W) * 100}%`,
                        transform: `translateX(${active / points.length > 0.6 ? 'calc(-100% - 8px)' : '8px'})`,
                    }}
                >
                    <p className="text-muted-foreground">
                        {formatDate(points[active].date)}
                    </p>
                    <p className="font-semibold text-foreground tabular-nums">
                        {valueLabel} {fmtValue(points[active].value)}
                    </p>
                </div>
            )}
        </div>
    );
}
