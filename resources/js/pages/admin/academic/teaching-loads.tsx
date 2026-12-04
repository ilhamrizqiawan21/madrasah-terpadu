import { Head, router } from '@inertiajs/react';
import { FileSpreadsheet } from 'lucide-react';
import type { ReactNode } from 'react';
import { Fragment } from 'react';
import TeachingLoadController from '@/actions/App/Http/Controllers/Admin/TeachingLoadController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Row = {
    subject: string;
    subject_code: string;
    classroom: string;
    grade: string;
    scheduled: number;
    target: number | null;
    jp: number;
};

type Load = {
    teacher_id: number;
    teacher: string;
    rows: Row[];
    subjects: number;
    classes: number;
    jp: number;
};

type Props = {
    teachers: { id: number; name: string }[];
    loads: Load[];
    teacherId: number | null;
    unitName: string | null;
    yearLabel: string | null;
    totals: { teachers: number; jp: number };
};

const ALL = 'all';

/**
 * Beban Mengajar Guru: mapel & kelas yang diajar tiap guru dan JP per minggu (dari jadwal;
 * target penugasan bila belum dijadwalkan). Dasar honor mengajar di Penggajian.
 */
export default function TeachingLoads({
    teachers,
    loads,
    teacherId,
    unitName,
    yearLabel,
    totals,
}: Props) {
    const selected = loads.length === 1 && teacherId !== null ? loads[0] : null;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Beban Mengajar Guru',
                    href: TeachingLoadController.index.url(),
                },
            ]}
        >
            <Head title="Beban Mengajar Guru" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Beban Mengajar Guru"
                    description={`Mata pelajaran, kelas, dan jam pelajaran (JP) per minggu tiap guru${unitName ? ` · ${unitName}` : ''}${yearLabel ? ` · ${yearLabel}` : ''}. Dipakai sebagai Jumlah JP di slip gaji.`}
                    actions={
                        <Button asChild variant="outline">
                            <a
                                href={TeachingLoadController.export.url({
                                    query: {
                                        teacher_id: teacherId ?? undefined,
                                    },
                                })}
                            >
                                <FileSpreadsheet
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Unduh Excel
                            </a>
                        </Button>
                    }
                />

                <div className="flex flex-wrap items-end gap-3">
                    <div className="w-full space-y-2 sm:w-auto">
                        <Label htmlFor="load-teacher">Guru</Label>
                        <Select
                            value={teacherId === null ? ALL : String(teacherId)}
                            onValueChange={(v) =>
                                router.get(
                                    TeachingLoadController.index.url(),
                                    { teacher_id: v === ALL ? undefined : v },
                                    { preserveScroll: true, replace: true },
                                )
                            }
                        >
                            <SelectTrigger
                                id="load-teacher"
                                className="w-full sm:w-72"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Semua guru</SelectItem>
                                {teachers.map((t) => (
                                    <SelectItem key={t.id} value={String(t.id)}>
                                        {t.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div className="grid gap-3 @2xl:grid-cols-3">
                    {selected ? (
                        <>
                            <StatTile
                                label="Mata pelajaran"
                                value={selected.subjects}
                                hint={selected.teacher}
                            />
                            <StatTile
                                label="Kelas"
                                value={selected.classes}
                                hint={`${selected.rows.length} mapel-kelas`}
                            />
                            <StatTile
                                label="Jam pelajaran per minggu"
                                value={`${selected.jp} JP`}
                                hint="Jumlah JP di slip gaji"
                            />
                        </>
                    ) : (
                        <>
                            <StatTile
                                label="Guru mengajar"
                                value={totals.teachers}
                            />
                            <StatTile
                                label="Total JP per minggu"
                                value={`${totals.jp} JP`}
                            />
                            <StatTile
                                label="Rata-rata per guru"
                                value={`${totals.teachers === 0 ? 0 : Math.round((totals.jp / totals.teachers) * 10) / 10} JP`}
                            />
                        </>
                    )}
                </div>

                {loads.length === 0 ? (
                    <EmptyState
                        title="Belum ada beban mengajar"
                        description="Beban terisi dari Penugasan Guru dan Jadwal Pelajaran semester ini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full min-w-[44rem] border-collapse text-sm">
                            <thead>
                                <tr className="border-b bg-muted/30 text-xs font-medium text-muted-foreground">
                                    <th className="w-12 px-2 py-2.5 text-center">
                                        No
                                    </th>
                                    <th className="px-3 py-2.5 text-left">
                                        Guru
                                    </th>
                                    <th className="px-3 py-2.5 text-left">
                                        Mata Pelajaran
                                    </th>
                                    <th className="w-24 px-3 py-2.5 text-center">
                                        Kelas
                                    </th>
                                    <th className="w-36 px-3 py-2.5 text-center">
                                        JP/Minggu
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {loads.map((t, i) => (
                                    <Fragment key={t.teacher_id}>
                                        {t.rows.map((r, j) => (
                                            <tr
                                                key={`${r.subject}-${r.classroom}`}
                                                className="border-b align-top"
                                            >
                                                {j === 0 && (
                                                    <>
                                                        <td
                                                            rowSpan={
                                                                t.rows.length +
                                                                1
                                                            }
                                                            className="border-r border-border/50 px-2 py-2.5 text-center tabular-nums"
                                                        >
                                                            {i + 1}
                                                        </td>
                                                        <th
                                                            scope="rowgroup"
                                                            rowSpan={
                                                                t.rows.length +
                                                                1
                                                            }
                                                            className="border-r border-border/50 px-3 py-2.5 text-left font-medium"
                                                        >
                                                            {t.teacher}
                                                        </th>
                                                    </>
                                                )}
                                                <td className="px-3 py-2.5 text-left">
                                                    {r.subject}
                                                </td>
                                                <td className="px-3 py-2.5 text-center tabular-nums">
                                                    {r.classroom}
                                                </td>
                                                <td
                                                    className="px-3 py-2.5 text-center whitespace-nowrap tabular-nums"
                                                    title={
                                                        r.scheduled > 0
                                                            ? 'Dari jadwal pelajaran'
                                                            : r.target !== null
                                                              ? 'Belum dijadwalkan: dari target JP penugasan'
                                                              : 'Belum dijadwalkan dan belum ada target JP di penugasan'
                                                    }
                                                >
                                                    {r.scheduled === 0 &&
                                                    r.target === null
                                                        ? '–'
                                                        : r.jp}
                                                    {r.scheduled === 0 && (
                                                        <span className="ml-1 text-xs text-muted-foreground">
                                                            {r.target === null
                                                                ? '(belum diatur)'
                                                                : '(target)'}
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                        <tr className="border-b bg-muted/40 font-semibold">
                                            <td
                                                className="px-3 py-2 text-right text-xs text-muted-foreground"
                                                colSpan={2}
                                            >
                                                {t.subjects} mapel · {t.classes}{' '}
                                                kelas
                                            </td>
                                            <td className="px-3 py-2 text-center tabular-nums">
                                                {t.jp} JP
                                            </td>
                                        </tr>
                                    </Fragment>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}

TeachingLoads.layout = (page: ReactNode) => page;
