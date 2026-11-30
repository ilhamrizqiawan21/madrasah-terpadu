import { useForm } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import LessonScheduleController from '@/actions/App/Http/Controllers/Admin/LessonScheduleController';
import { FormDialog } from '@/components/app/form-dialog';
import type { MasterOption } from '@/components/app/master-crud-page';
import {
    MasterCrudPage,
    masterLayout,
} from '@/components/app/master-crud-page';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { PaginatedResource } from '@/types';

type Row = {
    id: number;
    unit_id: number;
    unit_name: string;
    name: string;
    starts_at: string;
    ends_at: string;
    sort_order: number;
    kind: string;
    kind_label: string;
    weekday: number | null;
    weekday_label: string | null;
};

type Props = {
    rows: PaginatedResource<Row>;
    filters: { search: string; unit: number | null };
    unitOptions: MasterOption[];
    kindOptions: MasterOption[];
    weekdayOptions: MasterOption[];
    presetOptions: MasterOption[];
    emptyUnitIds: number[];
};

const ALL_DAYS = 'all';
const dot = (time: string) => time.replace(':', '.');

function PresetDialog({
    open,
    onOpenChange,
    units,
    presets,
}: {
    open: boolean;
    onOpenChange: (o: boolean) => void;
    units: MasterOption[];
    presets: MasterOption[];
}) {
    const form = useForm({
        unit_id: units[0]?.value ?? '',
        preset: presets[0]?.value ?? '',
    });

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(LessonScheduleController.applyPreset.url(), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const field = (
        id: 'unit_id' | 'preset',
        label: string,
        options: MasterOption[],
    ) => (
        <div className="grid gap-2">
            <Label htmlFor={`preset-${id}`}>{label}</Label>
            <Select
                value={form.data[id] || undefined}
                onValueChange={(v) => form.setData(id, v)}
            >
                <SelectTrigger id={`preset-${id}`}>
                    <SelectValue placeholder="Pilih" />
                </SelectTrigger>
                <SelectContent>
                    {options.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={form.errors[id]} />
        </div>
    );

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Isi dari preset jenjang"
            description="Membuat slot jam umum dan slot Jumat yang lebih pendek. Hanya untuk unit yang belum punya jam pelajaran; setelahnya tiap slot tetap bisa diubah."
            onSubmit={submit}
            processing={form.processing}
            submitLabel="Buat slot"
        >
            {field('unit_id', 'Unit', units)}
            {field('preset', 'Jenjang', presets)}
        </FormDialog>
    );
}

export default function LessonPeriods({
    rows,
    filters,
    unitOptions,
    kindOptions,
    weekdayOptions,
    presetOptions,
    emptyUnitIds,
}: Props) {
    const [presetOpen, setPresetOpen] = useState(false);
    const emptyUnits = unitOptions.filter((o) =>
        emptyUnitIds.includes(Number(o.value)),
    );

    return (
        <>
            <MasterCrudPage<Row>
                title="Jam Pelajaran"
                description="Slot jam per unit: pelajaran, istirahat, upacara, dan ibadah. Slot khusus satu hari (mis. Jumat) menggantikan slot umum pada hari itu."
                group="Akademik"
                itemNoun="slot jam"
                rows={rows}
                filters={filters}
                headerActions={
                    emptyUnits.length > 0 ? (
                        <Button
                            type="button"
                            variant="soft"
                            onClick={() => setPresetOpen(true)}
                        >
                            <Sparkles className="size-4" strokeWidth={1.75} />
                            Isi dari preset
                        </Button>
                    ) : undefined
                }
                filterSelects={[
                    {
                        key: 'unit',
                        label: 'Saring unit',
                        allLabel: 'Semua unit',
                        options: unitOptions,
                    },
                ]}
                searchPlaceholder="Cari nama slot"
                urls={{
                    index: LessonScheduleController.periods.url(),
                    store: LessonScheduleController.storePeriod.url(),
                    update: (id) =>
                        LessonScheduleController.updatePeriod.url(id),
                    destroy: (id) =>
                        LessonScheduleController.destroyPeriod.url(id),
                }}
                columns={[
                    {
                        key: 'sort_order',
                        label: 'No',
                        align: 'center',
                        render: (r) => r.sort_order,
                    },
                    {
                        key: 'name',
                        label: 'Nama slot',
                        render: (r) => (
                            <span className="font-medium">{r.name}</span>
                        ),
                    },
                    {
                        key: 'weekday',
                        label: 'Berlaku',
                        render: (r) => r.weekday_label ?? 'Tiap hari',
                    },
                    {
                        key: 'time',
                        label: 'Waktu',
                        className: 'tabular-nums whitespace-nowrap',
                        render: (r) => `${dot(r.starts_at)}–${dot(r.ends_at)}`,
                    },
                    {
                        key: 'kind',
                        label: 'Jenis',
                        render: (r) =>
                            r.kind === 'lesson' ? (
                                r.kind_label
                            ) : (
                                <StatusBadge variant="attention">
                                    {r.kind_label}
                                </StatusBadge>
                            ),
                    },
                    {
                        key: 'unit',
                        label: 'Unit',
                        className: 'hidden @3xl:table-cell',
                        render: (r) => r.unit_name,
                    },
                ]}
                fields={[
                    {
                        key: 'unit_id',
                        label: 'Unit',
                        type: 'select',
                        options: unitOptions,
                    },
                    {
                        key: 'weekday',
                        label: 'Berlaku',
                        type: 'select',
                        options: [
                            { value: ALL_DAYS, label: 'Tiap hari sekolah' },
                            ...weekdayOptions.map((o) => ({
                                value: o.value,
                                label: `Khusus ${o.label}`,
                            })),
                        ],
                    },
                    {
                        key: 'sort_order',
                        label: 'Urutan',
                        type: 'number',
                        required: true,
                    },
                    {
                        key: 'name',
                        label: 'Nama slot',
                        required: true,
                        placeholder: 'Mis. JP 1',
                    },
                    {
                        key: 'kind',
                        label: 'Jenis',
                        type: 'select',
                        options: kindOptions,
                    },
                    {
                        key: 'starts_at',
                        label: 'Mulai',
                        type: 'time',
                        required: true,
                    },
                    {
                        key: 'ends_at',
                        label: 'Selesai',
                        type: 'time',
                        required: true,
                    },
                ]}
                defaults={{
                    unit_id: unitOptions[0]?.value ?? '',
                    weekday: ALL_DAYS,
                    sort_order: '1',
                    name: '',
                    kind: 'lesson',
                    starts_at: '07:30',
                    ends_at: '08:05',
                }}
                toForm={(r) => ({
                    unit_id: String(r.unit_id),
                    weekday: r.weekday === null ? ALL_DAYS : String(r.weekday),
                    sort_order: String(r.sort_order),
                    name: r.name,
                    kind: r.kind,
                    starts_at: r.starts_at,
                    ends_at: r.ends_at,
                })}
                emptyDescription="Tambahkan slot jam (JP 1, JP 2, istirahat) atau isi dari preset jenjang agar jadwal mingguan bisa disusun."
            />
            {presetOpen && (
                <PresetDialog
                    open={presetOpen}
                    onOpenChange={setPresetOpen}
                    units={emptyUnits}
                    presets={presetOptions}
                />
            )}
        </>
    );
}

LessonPeriods.layout = masterLayout;
