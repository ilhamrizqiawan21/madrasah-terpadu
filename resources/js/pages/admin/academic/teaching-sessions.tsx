import { Head, router, useForm } from '@inertiajs/react';
import { CheckCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import TeachingSessionController from '@/actions/App/Http/Controllers/Admin/TeachingSessionController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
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
import type { BreadcrumbItem } from '@/types';

type Option = { value: string; label: string };
type Row = {
    key: string;
    cell_id: number;
    teacher_id: number;
    teacher: string;
    period: string;
    time: string;
    classroom: string;
    subject: string;
    session_id: number | null;
    status: 'taught' | 'substituted' | 'absent' | 'open' | null;
    actual: string | null;
    note: string | null;
};
type Props = {
    rows: Row[];
    filters: { unit: number; date: string };
    unitOptions: Option[];
    teacherOptions: Option[];
    statusLabels: Record<string, string>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Akademik', href: TeachingSessionController.index.url() },
    {
        title: 'Presensi Guru per JP',
        href: TeachingSessionController.index.url(),
    },
];

const VARIANT = {
    taught: 'success',
    substituted: 'default',
    absent: 'warning',
    open: 'warning',
} as const;

export default function TeachingSessions({
    rows,
    filters,
    unitOptions,
    teacherOptions,
    statusLabels,
}: Props) {
    const [replacing, setReplacing] = useState<Row | null>(null);
    const subForm = useForm({ substitute_id: '' });

    const visit = (next: Partial<typeof filters>) =>
        router.get(
            TeachingSessionController.index.url(),
            { ...filters, ...next },
            { preserveState: true, replace: true },
        );

    const record = (r: Row, status: 'taught' | 'absent') =>
        router.post(
            TeachingSessionController.record.url(),
            {
                cell_id: r.cell_id,
                teacher_id: r.teacher_id,
                date: filters.date,
                status,
            },
            { preserveScroll: true },
        );

    const submitSub = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();

        if (replacing === null) {
            return;
        }

        router.post(
            TeachingSessionController.substitute.url(),
            {
                cell_id: replacing.cell_id,
                teacher_id: replacing.teacher_id,
                substitute_id: Number(subForm.data.substitute_id),
                date: filters.date,
            },
            {
                preserveScroll: true,
                onSuccess: () => setReplacing(null),
                onError: (errs) =>
                    subForm.setError('substitute_id', errs.substitute_id ?? ''),
            },
        );
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'time',
            label: 'JP',
            className: 'whitespace-nowrap',
            render: (r) => (
                <div>
                    <div className="font-medium text-foreground">
                        {r.period}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {r.time}
                    </div>
                </div>
            ),
        },
        {
            key: 'class',
            label: 'Kelas · Mapel',
            render: (r) => `${r.classroom} · ${r.subject}`,
        },
        { key: 'teacher', label: 'Guru terjadwal', render: (r) => r.teacher },
        {
            key: 'status',
            label: 'Presensi',
            render: (r) =>
                r.status === null ? (
                    <span className="text-muted-foreground">Belum dicatat</span>
                ) : (
                    <div className="space-y-0.5">
                        <StatusBadge variant={VARIANT[r.status]}>
                            {statusLabels[r.status]}
                        </StatusBadge>
                        {r.status === 'substituted' && r.actual && (
                            <div className="text-xs text-muted-foreground">
                                Pengganti: {r.actual}
                            </div>
                        )}
                        {r.note && (
                            <div className="text-xs text-muted-foreground">
                                {r.note}
                            </div>
                        )}
                    </div>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            render: (r) => (
                <div className="flex flex-wrap gap-2">
                    {r.status !== 'open' && (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={r.status === 'taught'}
                                onClick={() => record(r, 'taught')}
                            >
                                Mengajar
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={r.status === 'absent'}
                                onClick={() => record(r, 'absent')}
                            >
                                Tidak hadir
                            </Button>
                        </>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => {
                            subForm.reset();
                            subForm.clearErrors();
                            setReplacing(r);
                        }}
                    >
                        Ganti guru
                    </Button>
                    {r.session_id !== null && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                router.delete(
                                    TeachingSessionController.clear.url(
                                        r.session_id as number,
                                    ),
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Hapus catatan
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout breadcrumbs={breadcrumbs}>
            <Head title="Presensi Guru per JP" />
            <div className="space-y-6">
                <PageHeader
                    title="Presensi Guru per JP"
                    description="Catat siapa yang benar-benar mengajar pada tiap JP. Bila dasar honor di Penggajian diset ke presensi, catatan ini menjadi jumlah JP honor; guru pengganti dibayar menggantikan guru terjadwal."
                    actions={
                        <Button
                            type="button"
                            variant="outline"
                            disabled={rows.length === 0}
                            onClick={() =>
                                router.post(
                                    TeachingSessionController.markAll.url(),
                                    {
                                        unit_id: filters.unit,
                                        date: filters.date,
                                    },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <CheckCheck className="mr-1.5 size-4" />
                            Tandai semua mengajar
                        </Button>
                    }
                />
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1.5">
                        <Label>Unit</Label>
                        <Select
                            value={String(filters.unit)}
                            onValueChange={(v) => visit({ unit: Number(v) })}
                        >
                            <SelectTrigger className="w-56" aria-label="Unit">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {unitOptions.map((u) => (
                                    <SelectItem key={u.value} value={u.value}>
                                        {u.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ts-date">Tanggal</Label>
                        <DateInput
                            id="ts-date"
                            className="w-44"
                            value={filters.date}
                            onChange={(e) => {
                                if (
                                    /^\d{4}-\d{2}-\d{2}$/.test(e.target.value)
                                ) {
                                    visit({ date: e.target.value });
                                }
                            }}
                        />
                    </div>
                </div>
                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => r.key}
                    empty={{
                        title: 'Tidak ada JP pada tanggal ini',
                        description:
                            'Jadwal pelajaran unit ini kosong pada hari tersebut, atau tanggal jatuh di hari tanpa jadwal.',
                    }}
                />
            </div>

            <FormDialog
                open={replacing !== null}
                onOpenChange={(o) => !o && setReplacing(null)}
                title="Tetapkan guru pengganti"
                description={
                    replacing
                        ? `${replacing.subject} ${replacing.classroom} (${replacing.time}), guru terjadwal ${replacing.teacher}. Honor JP ini dihitung sekali untuk pengganti.`
                        : undefined
                }
                onSubmit={submitSub}
                submitLabel="Tetapkan"
            >
                <div className="grid gap-1.5">
                    <Label>Guru pengganti</Label>
                    <Select
                        value={subForm.data.substitute_id}
                        onValueChange={(v) =>
                            subForm.setData('substitute_id', v)
                        }
                    >
                        <SelectTrigger aria-label="Guru pengganti">
                            <SelectValue placeholder="Pilih guru" />
                        </SelectTrigger>
                        <SelectContent>
                            {teacherOptions
                                .filter(
                                    (t) =>
                                        Number(t.value) !==
                                        replacing?.teacher_id,
                                )
                                .map((t) => (
                                    <SelectItem key={t.value} value={t.value}>
                                        {t.label}
                                    </SelectItem>
                                ))}
                        </SelectContent>
                    </Select>
                    {subForm.errors.substitute_id && (
                        <p className="text-xs text-destructive">
                            {subForm.errors.substitute_id}
                        </p>
                    )}
                </div>
            </FormDialog>
        </StaffLayout>
    );
}
