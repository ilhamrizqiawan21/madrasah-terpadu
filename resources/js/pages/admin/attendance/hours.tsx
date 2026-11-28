import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import AttendanceHoursController from '@/actions/App/Http/Controllers/Admin/AttendanceHoursController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import { StatusBadge } from '@/components/app/status-badge';
import { TimeInput } from '@/components/app/time-input';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type AttendanceHours = {
    check_in_opens_at: string;
    late_after: string;
    absent_after: string;
    check_out_opens_at: string;
};

type UnitRow = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    attendance: AttendanceHours;
};

type Props = {
    units: UnitRow[];
    defaultAttendance: AttendanceHours;
};

const HOUR_FIELDS: {
    key: keyof AttendanceHours;
    label: string;
    hint: string;
}[] = [
    {
        key: 'check_in_opens_at',
        label: 'Jam masuk dibuka',
        hint: 'Gerbang mulai menerima scan masuk siswa.',
    },
    {
        key: 'late_after',
        label: 'Terlambat setelah',
        hint: 'Scan setelah jam ini dicatat terlambat.',
    },
    {
        key: 'absent_after',
        label: 'Alpa setelah',
        hint: 'Siswa tanpa keterangan ditandai alpa setelah jam ini.',
    },
    {
        key: 'check_out_opens_at',
        label: 'Pulang mulai',
        hint: 'Scan pulang mulai dicatat sejak jam ini.',
    },
];

export default function AttendanceHoursPage({
    units,
    defaultAttendance,
}: Props) {
    const [editing, setEditing] = useState<UnitRow | null>(null);

    const form = useForm<AttendanceHours>({ ...defaultAttendance });

    const openEdit = (unit: UnitRow): void => {
        setEditing(unit);
        form.clearErrors();
        form.setData({ ...unit.attendance });
    };

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!editing) {
            return;
        }

        form.put(AttendanceHoursController.update.url(editing.id), {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    const columns: DataTableColumn<UnitRow>[] = [
        {
            key: 'unit',
            label: 'Unit',
            render: (unit) => (
                <div className="min-w-36">
                    <div className="font-medium text-foreground">
                        {unit.code}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {unit.name}
                    </div>
                </div>
            ),
        },
        ...HOUR_FIELDS.map((field): DataTableColumn<UnitRow> => ({
            key: field.key,
            label: field.label,
            align: 'center',
            className: 'tabular-nums whitespace-nowrap',
            render: (unit) => unit.attendance[field.key].replace(':', '.'),
        })),
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (unit) =>
                unit.is_active ? (
                    <StatusBadge variant="success">Aktif</StatusBadge>
                ) : (
                    <StatusBadge variant="muted">Nonaktif</StatusBadge>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (unit) => (
                <RowActions
                    onEdit={() => openEdit(unit)}
                    itemName={`jam absensi ${unit.code}`}
                />
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Jam Absensi',
                    href: AttendanceHoursController.index.url(),
                },
            ]}
        >
            <Head title="Jam Absensi" />

            <div className="space-y-6">
                <PageHeader
                    title="Jam Absensi"
                    description="Atur jam masuk, batas terlambat, batas alpa, dan jam pulang minimal per unit sekolah (WITA)."
                />

                <DataTable
                    columns={columns}
                    data={units}
                    rowKey={(unit) => unit.id}
                    empty={{
                        title: 'Belum ada unit sekolah',
                        description:
                            'Tambahkan unit sekolah di Pengaturan > Unit Sekolah terlebih dahulu.',
                    }}
                />
            </div>

            <FormDialog
                open={editing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEditing(null);
                    }
                }}
                title={
                    editing
                        ? `Atur jam absensi · ${editing.code}`
                        : 'Atur jam absensi'
                }
                description={
                    editing
                        ? `${editing.name}. Semua waktu dalam zona WITA dan berlaku untuk scan gerbang serta penandaan alpa harian.`
                        : undefined
                }
                submitLabel="Simpan jam"
                onSubmit={submit}
                processing={form.processing}
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {HOUR_FIELDS.map((field) => {
                        const id = `hours-${field.key}`;

                        return (
                            <div
                                key={field.key}
                                className="grid content-start gap-2"
                            >
                                <Label htmlFor={id}>{field.label}</Label>
                                <TimeInput
                                    id={id}
                                    value={form.data[field.key]}
                                    onChange={(value) =>
                                        form.setData(field.key, value)
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        form.errors[field.key],
                                    )}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {field.hint}
                                </p>
                                <InputError message={form.errors[field.key]} />
                            </div>
                        );
                    })}
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

AttendanceHoursPage.layout = (page: ReactNode) => page;
