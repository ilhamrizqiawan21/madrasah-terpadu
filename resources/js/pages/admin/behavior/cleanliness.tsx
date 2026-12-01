import { Head, router } from '@inertiajs/react';
import { Award, Sparkles, ThumbsDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import CleanlinessController from '@/actions/App/Http/Controllers/Admin/CleanlinessController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DateInput } from '@/components/app/date-input';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';
import { MonthInput } from '@/components/app/month-input';

type Aspect = 'floor' | 'trash' | 'shelf' | 'arrangement';

type Row = {
    classroom_id: number;
    label: string;
    floor: number | null;
    trash: number | null;
    shelf: number | null;
    arrangement: number | null;
    note: string;
};

type Rank = {
    classroom_id: number;
    label: string;
    average: number;
    days: number;
    awarded_top: boolean;
    awarded_low: boolean;
};

type Props = {
    rows: Row[];
    ranking: Rank[];
    filters: { date: string; period: string };
    canAward: boolean;
};

const ASPECTS: { key: Aspect; label: string }[] = [
    { key: 'floor', label: 'Lantai' },
    { key: 'trash', label: 'Sampah' },
    { key: 'shelf', label: 'Rak/meja' },
    { key: 'arrangement', label: 'Penataan' },
];

type Draft = Record<Aspect, string> & { note: string };

function toDraft(row: Row): Draft {
    return {
        floor: row.floor?.toString() ?? '',
        trash: row.trash?.toString() ?? '',
        shelf: row.shelf?.toString() ?? '',
        arrangement: row.arrangement?.toString() ?? '',
        note: row.note,
    };
}

export default function Cleanliness({
    rows,
    ranking,
    filters,
    canAward,
}: Props) {
    const [drafts, setDrafts] = useState<Record<number, Draft>>(() =>
        Object.fromEntries(rows.map((r) => [r.classroom_id, toDraft(r)])),
    );
    const [saving, setSaving] = useState(false);
    const [awarding, setAwarding] = useState<{
        rank: Rank;
        kind: 'top' | 'low';
    } | null>(null);

    function visit(next: Partial<Props['filters']>) {
        router.get(
            CleanlinessController.index.url({
                query: { ...filters, ...next },
            }),
            {},
            { preserveState: false, replace: true },
        );
    }

    function setValue(id: number, key: keyof Draft, value: string) {
        setDrafts((prev) => ({ ...prev, [id]: { ...prev[id], [key]: value } }));
    }

    const filled = rows.filter((r) =>
        ASPECTS.every((a) => drafts[r.classroom_id]?.[a.key] !== ''),
    );

    function save() {
        setSaving(true);
        router.post(
            CleanlinessController.store.url(),
            {
                date: filters.date,
                rows: filled.map((r) => ({
                    classroom_id: r.classroom_id,
                    floor: Number(drafts[r.classroom_id].floor),
                    trash: Number(drafts[r.classroom_id].trash),
                    shelf: Number(drafts[r.classroom_id].shelf),
                    arrangement: Number(drafts[r.classroom_id].arrangement),
                    note: drafts[r.classroom_id].note || null,
                })),
            },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    }

    const total = (d: Draft): number | null =>
        ASPECTS.every((a) => d[a.key] !== '')
            ? ASPECTS.reduce((sum, a) => sum + Number(d[a.key]), 0)
            : null;

    return (
        <>
            <Head title="Kebersihan Kelas" />
            <div className="space-y-6">
                <PageHeader
                    title="Kebersihan kelas"
                    description="Nilai tiap aspek 0–25 (total 100). Peringkat bulanan dipakai untuk memberi poin kebaikan ke kelas terbersih dan poin pelanggaran ke kelas yang kurang bersih."
                    icon={Sparkles}
                />

                <section className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <h2 className="font-semibold">Penilaian harian</h2>
                            <DateInput
                                value={filters.date}
                                onChange={(e) =>
                                    visit({ date: e.target.value })
                                }
                                className="w-[170px]"
                                aria-label="Tanggal penilaian"
                            />
                        </div>
                        <Button
                            onClick={save}
                            disabled={saving || filled.length === 0}
                        >
                            Simpan {filled.length} kelas
                        </Button>
                    </div>

                    {rows.length === 0 ? (
                        <EmptyState
                            icon={Sparkles}
                            title="Belum ada kelas"
                            description="Kelas aktif pada tahun ajaran berjalan akan muncul di sini."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-xs text-muted-foreground">
                                    <tr className="border-b border-border">
                                        <th className="py-2 text-left font-medium">
                                            Kelas
                                        </th>
                                        {ASPECTS.map((a) => (
                                            <th
                                                key={a.key}
                                                className="px-1 py-2 font-medium"
                                            >
                                                {a.label}
                                            </th>
                                        ))}
                                        <th className="px-2 py-2 font-medium">
                                            Total
                                        </th>
                                        <th className="py-2 text-left font-medium">
                                            Catatan
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {rows.map((r) => {
                                        const d = drafts[r.classroom_id];
                                        const t = total(d);

                                        return (
                                            <tr key={r.classroom_id}>
                                                <td className="py-2 pr-2 text-left font-medium whitespace-nowrap">
                                                    {r.label}
                                                </td>
                                                {ASPECTS.map((a) => (
                                                    <td
                                                        key={a.key}
                                                        className="px-1 py-1.5"
                                                    >
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            max={25}
                                                            inputMode="numeric"
                                                            className="mx-auto w-16 text-center"
                                                            aria-label={`${a.label} ${r.label}`}
                                                            value={d[a.key]}
                                                            onChange={(e) =>
                                                                setValue(
                                                                    r.classroom_id,
                                                                    a.key,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                ))}
                                                <td className="px-2 text-center font-semibold tabular-nums">
                                                    {t ?? '—'}
                                                </td>
                                                <td className="py-1.5">
                                                    <Input
                                                        className="min-w-40"
                                                        maxLength={255}
                                                        aria-label={`Catatan ${r.label}`}
                                                        value={d.note}
                                                        onChange={(e) =>
                                                            setValue(
                                                                r.classroom_id,
                                                                'note',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 className="font-semibold">Peringkat bulanan</h2>
                        <MonthInput
                            value={filters.period}
                            onChange={(e) =>
                                e.target.value &&
                                visit({ period: e.target.value })
                            }
                            className="w-[170px]"
                            aria-label="Bulan peringkat"
                        />
                    </div>

                    {ranking.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada penilaian di bulan ini.
                        </p>
                    ) : (
                        <ol className="divide-y divide-border">
                            {ranking.map((r, i) => {
                                const isTop = i === 0;
                                const isLow =
                                    i === ranking.length - 1 &&
                                    ranking.length > 1;

                                return (
                                    <li
                                        key={r.classroom_id}
                                        className="flex flex-wrap items-center gap-3 py-2.5 text-sm"
                                    >
                                        <span
                                            className={cn(
                                                'flex size-7 items-center justify-center rounded-full text-xs font-semibold',
                                                isTop
                                                    ? 'bg-success text-success-foreground'
                                                    : 'bg-muted text-muted-foreground',
                                            )}
                                        >
                                            {i + 1}
                                        </span>
                                        <span className="min-w-32 flex-1 font-medium">
                                            {r.label}
                                        </span>
                                        <span className="text-muted-foreground tabular-nums">
                                            rata-rata {r.average} · {r.days}{' '}
                                            hari
                                        </span>
                                        {canAward &&
                                            isTop &&
                                            (r.awarded_top ? (
                                                <StatusBadge variant="success">
                                                    Poin juara diberikan
                                                </StatusBadge>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setAwarding({
                                                            rank: r,
                                                            kind: 'top',
                                                        })
                                                    }
                                                >
                                                    <Award className="mr-1.5 size-4" />
                                                    Beri poin kebaikan
                                                </Button>
                                            ))}
                                        {canAward &&
                                            isLow &&
                                            (r.awarded_low ? (
                                                <StatusBadge variant="destructive">
                                                    Poin pelanggaran diberikan
                                                </StatusBadge>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setAwarding({
                                                            rank: r,
                                                            kind: 'low',
                                                        })
                                                    }
                                                >
                                                    <ThumbsDown className="mr-1.5 size-4" />
                                                    Beri poin pelanggaran
                                                </Button>
                                            ))}
                                    </li>
                                );
                            })}
                        </ol>
                    )}
                </section>
            </div>

            <ConfirmDialog
                open={awarding !== null}
                onOpenChange={(o) => !o && setAwarding(null)}
                title={
                    awarding?.kind === 'top'
                        ? 'Beri poin kebaikan ke kelas terbersih?'
                        : 'Beri poin pelanggaran ke kelas kurang bersih?'
                }
                description={`Semua siswa ${awarding?.rank.label ?? ''} mendapat catatan di buku saku untuk bulan ${filters.period}. Hanya bisa sekali per bulan.`}
                confirmLabel="Beri poin"
                variant={awarding?.kind === 'low' ? 'destructive' : 'default'}
                onConfirm={() => {
                    if (awarding) {
                        router.post(
                            CleanlinessController.award.url(
                                awarding.rank.classroom_id,
                            ),
                            { period: filters.period, kind: awarding.kind },
                            {
                                preserveScroll: true,
                                onFinish: () => setAwarding(null),
                            },
                        );
                    }
                }}
            />
        </>
    );
}

Cleanliness.layout = (page: ReactNode) => (
    <StaffLayout
        breadcrumbs={[
            { title: 'Kesiswaan & Asrama', href: '#' },
            {
                title: 'Kebersihan kelas',
                href: CleanlinessController.index.url(),
            },
        ]}
    >
        {page}
    </StaffLayout>
);
