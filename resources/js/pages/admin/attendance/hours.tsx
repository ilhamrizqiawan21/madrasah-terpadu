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
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type AttendanceHours = {
    check_in_opens_at: string;
    late_after: string;
    absent_after: string;
    check_out_opens_at: string;
};

type DayOverrides = Record<string, AttendanceHours>;

type UnitRow = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    attendance: AttendanceHours & { day_overrides?: DayOverrides | [] };
};

type HoursForm = AttendanceHours & { day_overrides: DayOverrides };

const DAYS: { key: string; label: string; short: string }[] = [
    { key: '1', label: 'Senin', short: 'Sen' },
    { key: '2', label: 'Selasa', short: 'Sel' },
    { key: '3', label: 'Rabu', short: 'Rab' },
    { key: '4', label: 'Kamis', short: 'Kam' },
    { key: '5', label: 'Jumat', short: 'Jum' },
    { key: '6', label: 'Sabtu', short: 'Sab' },
    { key: '7', label: 'Ahad', short: 'Ahd' },
];

const toBase = (a: AttendanceHours): AttendanceHours => ({
    check_in_opens_at: a.check_in_opens_at,
    late_after: a.late_after,
    absent_after: a.absent_after,
    check_out_opens_at: a.check_out_opens_at,
});

const overridesOf = (unit: UnitRow): DayOverrides =>
    Array.isArray(unit.attendance.day_overrides)
        ? {}
        : (unit.attendance.day_overrides ?? {});

const dot = (t: string): string => t.slice(0, 5).replace(':', '.');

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

    const form = useForm<HoursForm>({
        ...defaultAttendance,
        day_overrides: {},
    });

    const openEdit = (unit: UnitRow): void => {
        setEditing(unit);
        form.clearErrors();
        form.setData({
            ...toBase(unit.attendance),
            day_overrides: { ...overridesOf(unit) },
        });
    };

    const toggleDay = (day: string, on: boolean): void => {
        const next = { ...form.data.day_overrides };
        if (on) {
            next[day] = toBase(form.data);
        } else {
            delete next[day];
        }
        form.setData('day_overrides', next);
    };

    const setDayField = (
        day: string,
        key: keyof AttendanceHours,
        value: string,
    ): void => {
        form.setData('day_overrides', {
            ...form.data.day_overrides,
            [day]: { ...form.data.day_overrides[day], [key]: value },
        });
    };

    const dayError = (day: string): string | undefined => {
        const errors = form.errors as Record<string, string | undefined>;

        return HOUR_FIELDS.map(
            (f) => errors[`day_overrides.${day}.${f.key}`],
        ).find(Boolean);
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
            key: 'day_overrides',
            label: 'Jam khusus',
            render: (unit) => {
                const entries = Object.entries(overridesOf(unit));
                if (entries.length === 0) {
                    return (
                        <span className="text-xs text-muted-foreground">
                            Sama setiap hari
                        </span>
                    );
                }

                return (
                    <ul className="space-y-0.5 text-xs whitespace-nowrap tabular-nums">
                        {entries.map(([day, h]) => (
                            <li key={day}>
                                <span className="font-medium">
                                    {DAYS.find((d) => d.key === day)?.short}
                                </span>{' '}
                                masuk {dot(h.check_in_opens_at)}, telat{' '}
                                {dot(h.late_after)}, pulang{' '}
                                {dot(h.check_out_opens_at)}
                            </li>
                        ))}
                    </ul>
                );
            },
        },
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

                <fieldset className="mt-6 space-y-3 border-t border-border pt-4">
                    <legend className="text-sm font-medium">
                        Jam khusus per hari
                    </legend>
                    <p className="text-xs text-muted-foreground">
                        Misalnya Jumat pulang lebih awal. Hari yang tidak
                        dicentang memakai jam di atas.
                    </p>
                    {DAYS.map((day) => {
                        const value = form.data.day_overrides[day.key];
                        const error = dayError(day.key);

                        return (
                            <div key={day.key} className="space-y-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={value !== undefined}
                                        onCheckedChange={(checked) =>
                                            toggleDay(day.key, checked === true)
                                        }
                                    />
                                    {day.label}
                                </label>
                                {value && (
                                    <div className="grid grid-cols-2 gap-2 pl-6 sm:grid-cols-4">
                                        {HOUR_FIELDS.map((field) => (
                                            <div
                                                key={field.key}
                                                className="grid gap-1"
                                            >
                                                <span className="text-xs text-muted-foreground">
                                                    {field.label}
                                                </span>
                                                <TimeInput
                                                    aria-label={`${field.label} hari ${day.label}`}
                                                    value={value[field.key]}
                                                    onChange={(v) =>
                                                        setDayField(
                                                            day.key,
                                                            field.key,
                                                            v,
                                                        )
                                                    }
                                                    required
                                                />
                                            </div>
                                        ))}
                                        {error && (
                                            <div className="col-span-full">
                                                <InputError message={error} />
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </fieldset>
            </FormDialog>
        </StaffLayout>
    );
}

AttendanceHoursPage.layout = (page: ReactNode) => page;
