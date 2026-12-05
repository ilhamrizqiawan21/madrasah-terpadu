import { useForm } from '@inertiajs/react';
import { CalendarClock, Pencil, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import { DateTimeInput } from '@/components/app/date-time-input';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
import { StatusBadge } from '@/components/app/status-badge';
import { Field, Panel } from '@/components/ppdb/wave/panel';
import type { WaveDetail, WaveSession } from '@/components/ppdb/wave/types';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';

const clock = (value: string): string => value.slice(11, 16).replace(':', '.');

export function ScheduleTab({ wave }: { wave: WaveDetail }) {
    const [editing, setEditing] = useState<WaveSession | 'new' | null>(null);
    const announced = wave.announced_at !== null;
    const deadlineForm = useForm({
        flow: 'staged',
        selection_booking_deadline: wave.selection_booking_deadline ?? '',
    });
    const sessionForm = useForm({
        starts_at: '',
        ends_at: '',
        capacity: '20',
        is_active: true,
    });

    const open = (session: WaveSession | 'new'): void => {
        sessionForm.clearErrors();
        sessionForm.setData(
            session === 'new'
                ? {
                      starts_at: '',
                      ends_at: '',
                      capacity: '20',
                      is_active: true,
                  }
                : {
                      starts_at: session.starts_at,
                      ends_at: session.ends_at,
                      capacity: String(session.capacity ?? ''),
                      is_active: session.is_active,
                  },
        );
        setEditing(session);
    };
    const saveSession = (e: FormEvent): void => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        };
        if (editing === 'new') {
            sessionForm.post(
                PpdbSelectionSessionController.storeSession.url(wave.id),
                options,
            );
        } else if (editing) {
            sessionForm.put(
                PpdbSelectionSessionController.updateSession.url(editing.id),
                options,
            );
        }
    };
    const saveDeadline = (e: FormEvent): void => {
        e.preventDefault();
        deadlineForm.put(
            PpdbSelectionSessionController.configureFlow.url(wave.id),
            { preserveScroll: true },
        );
    };
    const sessionErrors = sessionForm.errors as Record<string, string>;

    return (
        <div className="space-y-4">
            <form onSubmit={saveDeadline}>
                <Panel
                    title="Batas pilih jadwal"
                    description="Pendaftar yang belum memilih jadwal sampai batas ini otomatis gugur."
                    footer={
                        announced ? undefined : (
                            <Button
                                type="submit"
                                disabled={deadlineForm.processing}
                            >
                                Simpan batas
                            </Button>
                        )
                    }
                >
                    {announced ? (
                        <p className="text-sm">
                            {wave.selection_booking_deadline
                                ? `${formatDate(wave.selection_booking_deadline)}, ${clock(wave.selection_booking_deadline)} WITA`
                                : 'Tidak diatur'}
                            . Tidak bisa diubah karena hasil sudah diumumkan.
                        </p>
                    ) : (
                        <div className="max-w-sm">
                            <Field
                                id="w-deadline"
                                label="Tanggal dan jam (WITA)"
                                error={
                                    deadlineForm.errors
                                        .selection_booking_deadline ??
                                    deadlineForm.errors.flow
                                }
                            >
                                <DateTimeInput
                                    id="w-deadline"
                                    value={
                                        deadlineForm.data
                                            .selection_booking_deadline
                                    }
                                    onChange={(v) =>
                                        deadlineForm.setData(
                                            'selection_booking_deadline',
                                            v,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                    )}
                </Panel>
            </form>

            <Panel
                title="Jadwal tes dan wawancara"
                description="Pendaftar memilih salah satu jadwal ini setelah formulir lunas."
                action={
                    announced ? undefined : (
                        <Button type="button" onClick={() => open('new')}>
                            <Plus className="size-4" />
                            Tambah jadwal
                        </Button>
                    )
                }
            >
                {wave.sessions.length === 0 ? (
                    <EmptyState
                        icon={CalendarClock}
                        title="Belum ada jadwal"
                        description="Tambahkan minimal satu jadwal agar pendaftar bisa memilih."
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {wave.sessions.map((s) => (
                            <li
                                key={s.id}
                                className="flex items-center gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">
                                        {formatDate(s.starts_at)}
                                    </p>
                                    <p className="text-sm text-muted-foreground tabular-nums">
                                        {clock(s.starts_at)}–{clock(s.ends_at)}{' '}
                                        WITA, terisi {s.booked_count} dari{' '}
                                        {s.capacity ?? '—'}
                                    </p>
                                </div>
                                {s.is_active ? null : (
                                    <StatusBadge variant="muted">
                                        Disembunyikan
                                    </StatusBadge>
                                )}
                                {announced ? null : (
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        aria-label={`Ubah jadwal ${formatDate(s.starts_at)}`}
                                        onClick={() => open(s)}
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>

            <FormDialog
                open={editing !== null}
                onOpenChange={(o) => !o && setEditing(null)}
                title={editing === 'new' ? 'Tambah jadwal' : 'Ubah jadwal'}
                onSubmit={saveSession}
                processing={sessionForm.processing}
                submitLabel="Simpan jadwal"
            >
                <div className="space-y-4">
                    <Field
                        id="ses-start"
                        label="Mulai (WITA)"
                        error={sessionErrors.starts_at}
                    >
                        <DateTimeInput
                            id="ses-start"
                            value={sessionForm.data.starts_at}
                            onChange={(v) =>
                                sessionForm.setData('starts_at', v)
                            }
                        />
                    </Field>
                    <Field
                        id="ses-end"
                        label="Selesai (WITA)"
                        error={sessionErrors.ends_at}
                    >
                        <DateTimeInput
                            id="ses-end"
                            value={sessionForm.data.ends_at}
                            onChange={(v) => sessionForm.setData('ends_at', v)}
                        />
                    </Field>
                    <Field
                        id="ses-cap"
                        label="Jumlah peserta maksimal"
                        error={sessionErrors.capacity ?? sessionErrors.session}
                    >
                        <Input
                            id="ses-cap"
                            type="number"
                            inputMode="numeric"
                            min={1}
                            value={sessionForm.data.capacity}
                            onChange={(e) =>
                                sessionForm.setData('capacity', e.target.value)
                            }
                        />
                    </Field>
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="ses-active"
                            checked={sessionForm.data.is_active}
                            onCheckedChange={(c) =>
                                sessionForm.setData('is_active', c === true)
                            }
                        />
                        <Label htmlFor="ses-active">
                            Bisa dipilih pendaftar
                        </Label>
                    </div>
                </div>
            </FormDialog>
        </div>
    );
}
