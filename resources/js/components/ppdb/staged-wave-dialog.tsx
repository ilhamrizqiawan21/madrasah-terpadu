import { useForm } from '@inertiajs/react';
import { Plus, Save, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import PpdbRequirementController from '@/actions/App/Http/Controllers/Admin/PpdbRequirementController';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatRupiah } from '@/lib/format';

export type StagedWaveItem = {
    requirement_preset?: {
        key: string;
        label: string;
        type: 'text' | 'file';
        is_required: boolean;
        help_text: string | null;
    }[];
    id: number;
    name: string;
    unit: string;
    flow?: string;
    selection_booking_deadline?: string | null;
    entrance_fee?: number | null;
    entrance_fee_male?: number | null;
    entrance_fee_female?: number | null;
    announced_at: string | null;
    requirement_version?: number;
    sessions?: {
        id: number;
        starts_at: string;
        ends_at: string;
        capacity: number | null;
        booked_count: number;
        is_active: boolean;
    }[];
    requirement_definitions?: {
        id?: number;
        key: string;
        label: string;
        type: 'text' | 'file';
        is_required: boolean;
        help_text: string | null;
    }[];
};

type ReqRow = {
    key: string;
    label: string;
    type: 'text' | 'file';
    is_required: boolean;
    help_text: string;
};

type Props = {
    wave: StagedWaveItem | null;
    onClose: () => void;
};

export function StagedWaveDialog({ wave, onClose }: Props) {
    const flowForm = useForm({
        flow: 'legacy',
        selection_booking_deadline: '',
    });
    const feeForm = useForm({
        entrance_fee: '',
        entrance_fee_male: '',
        entrance_fee_female: '',
    });
    const sessionForm = useForm({
        starts_at: '',
        ends_at: '',
        capacity: '20',
        is_active: true,
    });
    const [reqItems, setReqItems] = useState<ReqRow[]>([]);
    const reqForm = useForm<{ items: ReqRow[] }>({ items: [] });

    useEffect(() => {
        if (!wave) {
            return;
        }
        flowForm.setData({
            flow: wave.flow ?? 'legacy',
            selection_booking_deadline: wave.selection_booking_deadline ?? '',
        });
        flowForm.clearErrors();
        feeForm.setData({
            entrance_fee_male: wave.entrance_fee_male
                ? String(wave.entrance_fee_male)
                : '',
            entrance_fee_female: wave.entrance_fee_female
                ? String(wave.entrance_fee_female)
                : '',
            entrance_fee:
                wave.entrance_fee !== null && wave.entrance_fee !== undefined
                    ? String(wave.entrance_fee)
                    : '',
        });
        feeForm.clearErrors();
        sessionForm.reset();
        sessionForm.clearErrors();
        setReqItems(
            (wave.requirement_definitions ?? []).map((r) => ({
                key: r.key,
                label: r.label,
                type: r.type,
                is_required: r.is_required,
                help_text: r.help_text ?? '',
            })),
        );
        reqForm.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [wave?.id, wave?.requirement_version, wave?.sessions?.length]);

    if (!wave) {
        return null;
    }

    const saveFlow = (e: FormEvent): void => {
        e.preventDefault();
        flowForm.put(
            PpdbSelectionSessionController.configureFlow.url(wave.id),
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Alur gelombang diperbarui.'),
            },
        );
    };

    const saveFee = (e: FormEvent): void => {
        e.preventDefault();
        feeForm.put(
            PpdbSelectionSessionController.configureEntranceFee.url(wave.id),
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success('Nominal uang pangkal tersimpan.'),
            },
        );
    };

    const addSession = (e: FormEvent): void => {
        e.preventDefault();
        sessionForm.post(
            PpdbSelectionSessionController.storeSession.url(wave.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Sesi seleksi ditambahkan.');
                    sessionForm.reset();
                },
            },
        );
    };

    const saveRequirements = (e: FormEvent): void => {
        e.preventDefault();
        reqForm.transform(() => ({ items: reqItems }));
        reqForm.put(PpdbRequirementController.updateDefinitions.url(wave.id), {
            preserveScroll: true,
            onSuccess: () => toast.success('Definisi persyaratan disimpan.'),
        });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-x-hidden overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        Alur bertahap, sesi &amp; persyaratan · {wave.name}
                    </DialogTitle>
                    <DialogDescription>
                        {wave.unit} · Versi persyaratan aktif: v
                        {wave.requirement_version ?? 1}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-6">
                    <form
                        onSubmit={saveFlow}
                        className="space-y-3 rounded-lg border border-border p-3.5"
                    >
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-semibold">
                                1. Alur &amp; batas pilih sesi
                            </h3>
                            <StatusBadge
                                variant={
                                    wave.flow === 'staged' ? 'success' : 'muted'
                                }
                            >
                                {wave.flow === 'staged'
                                    ? 'Bertahap (ADR-053)'
                                    : 'Legacy (ADR-052)'}
                            </StatusBadge>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="sw-flow">Alur gelombang</Label>
                                <Select
                                    value={flowForm.data.flow}
                                    onValueChange={(v) =>
                                        flowForm.setData('flow', v)
                                    }
                                >
                                    <SelectTrigger id="sw-flow">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="legacy">
                                            Legacy (ADR-052)
                                        </SelectItem>
                                        <SelectItem value="staged">
                                            Bertahap (ADR-053)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={flowForm.errors.flow} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="sw-deadline">
                                    Batas pilih sesi (WITA)
                                </Label>
                                <Input
                                    id="sw-deadline"
                                    type="datetime-local"
                                    value={
                                        flowForm.data.selection_booking_deadline
                                    }
                                    onChange={(e) =>
                                        flowForm.setData(
                                            'selection_booking_deadline',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        flowForm.errors
                                            .selection_booking_deadline
                                    }
                                />
                            </div>
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={flowForm.processing}
                        >
                            <Save className="size-3.5" />
                            Simpan alur
                        </Button>
                    </form>

                    {wave.flow === 'staged' ? (
                        <>
                            <form
                                onSubmit={saveFee}
                                className="space-y-3 rounded-lg border border-border p-3.5"
                            >
                                <h3 className="text-sm font-semibold">
                                    2. Uang pangkal gelombang
                                </h3>
                                <div className="flex flex-wrap items-end gap-3">
                                    <div className="grid flex-1 gap-1.5">
                                        <Label htmlFor="sw-fee">
                                            Nominal umum uang pangkal (Rp)
                                        </Label>
                                        <Input
                                            id="sw-fee"
                                            type="number"
                                            min={1}
                                            inputMode="numeric"
                                            value={feeForm.data.entrance_fee}
                                            disabled={
                                                wave.announced_at !== null
                                            }
                                            onChange={(e) =>
                                                feeForm.setData(
                                                    'entrance_fee',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                feeForm.errors.entrance_fee
                                            }
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={
                                            feeForm.processing ||
                                            wave.announced_at !== null
                                        }
                                    >
                                        Simpan uang pangkal
                                    </Button>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {(
                                        [
                                            'entrance_fee_male',
                                            'entrance_fee_female',
                                        ] as const
                                    ).map((key) => (
                                        <div key={key} className="grid gap-1.5">
                                            <Label htmlFor={key}>
                                                {key === 'entrance_fee_male'
                                                    ? 'Laki-laki (Rp)'
                                                    : 'Perempuan (Rp)'}
                                            </Label>
                                            <Input
                                                id={key}
                                                type="number"
                                                min={1}
                                                inputMode="numeric"
                                                placeholder="Mengikuti nominal umum"
                                                value={feeForm.data[key]}
                                                disabled={
                                                    wave.announced_at !== null
                                                }
                                                onChange={(e) =>
                                                    feeForm.setData(
                                                        key,
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={feeForm.errors[key]}
                                            />
                                        </div>
                                    ))}
                                </div>
                                {wave.entrance_fee ? (
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Saat ini:{' '}
                                        {formatRupiah(wave.entrance_fee)}
                                        {wave.announced_at
                                            ? ' (dibekukan karena hasil sudah diumumkan)'
                                            : ''}
                                    </p>
                                ) : null}
                            </form>

                            <div className="space-y-3 rounded-lg border border-border p-3.5">
                                <h3 className="text-sm font-semibold">
                                    3. Sesi seleksi berkuota
                                </h3>
                                {(wave.sessions ?? []).length === 0 ? (
                                    <p className="text-xs text-muted-foreground">
                                        Belum ada sesi seleksi.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-border rounded-md border border-border text-xs">
                                        {(wave.sessions ?? []).map((s) => (
                                            <li
                                                key={s.id}
                                                className="flex items-center justify-between gap-2 px-3 py-2"
                                            >
                                                <span className="tabular-nums">
                                                    {s.starts_at.replace(
                                                        'T',
                                                        ' ',
                                                    )}{' '}
                                                    – {s.ends_at.slice(11, 16)}{' '}
                                                    WITA
                                                </span>
                                                <span className="text-muted-foreground tabular-nums">
                                                    {s.booked_count}/
                                                    {s.capacity ?? '—'} kursi
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <form
                                    onSubmit={addSession}
                                    className="grid gap-2.5 sm:grid-cols-3"
                                >
                                    <div className="grid gap-1">
                                        <Label htmlFor="sw-s-start">
                                            Mulai (WITA)
                                        </Label>
                                        <Input
                                            id="sw-s-start"
                                            type="datetime-local"
                                            value={sessionForm.data.starts_at}
                                            onChange={(e) =>
                                                sessionForm.setData(
                                                    'starts_at',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                sessionForm.errors.starts_at
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="sw-s-end">
                                            Selesai (WITA)
                                        </Label>
                                        <Input
                                            id="sw-s-end"
                                            type="datetime-local"
                                            value={sessionForm.data.ends_at}
                                            onChange={(e) =>
                                                sessionForm.setData(
                                                    'ends_at',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={sessionForm.errors.ends_at}
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="sw-s-cap">Kuota</Label>
                                        <Input
                                            id="sw-s-cap"
                                            type="number"
                                            min={1}
                                            value={sessionForm.data.capacity}
                                            onChange={(e) =>
                                                sessionForm.setData(
                                                    'capacity',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                sessionForm.errors.capacity
                                            }
                                        />
                                    </div>
                                    <div className="sm:col-span-3">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="outline"
                                            disabled={sessionForm.processing}
                                        >
                                            <Plus className="size-3.5" />
                                            Tambah sesi
                                        </Button>
                                    </div>
                                </form>
                            </div>

                            <form
                                onSubmit={saveRequirements}
                                className="space-y-3 rounded-lg border border-border p-3.5"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="text-sm font-semibold">
                                        4. Persyaratan ketik &amp; unggah (v
                                        {wave.requirement_version ?? 1})
                                    </h3>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setReqItems((prev) => [
                                                ...prev,
                                                {
                                                    key: '',
                                                    label: '',
                                                    type: 'text',
                                                    is_required: true,
                                                    help_text: '',
                                                },
                                            ])
                                        }
                                    >
                                        <Plus className="size-3.5" />
                                        Tambah butir
                                    </Button>
                                </div>
                                {reqItems.length === 0 &&
                                    (wave.requirement_preset ?? []).length >
                                        0 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setReqItems(
                                                    (
                                                        wave.requirement_preset ??
                                                        []
                                                    ).map((item) => ({
                                                        ...item,
                                                        help_text:
                                                            item.help_text ??
                                                            '',
                                                    })),
                                                )
                                            }
                                        >
                                            Gunakan rancangan persyaratan{' '}
                                            {wave.unit}
                                        </Button>
                                    )}
                                {reqItems.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">
                                        Belum ada definisi persyaratan
                                        terstruktur. Tambahkan butir isian ketik
                                        atau unggah berkas.
                                    </p>
                                ) : (
                                    <div className="space-y-2.5">
                                        {reqItems.map((item, idx) => (
                                            <div
                                                key={idx}
                                                className="grid gap-2 rounded-md border border-border p-2.5 sm:grid-cols-12"
                                            >
                                                <Input
                                                    className="sm:col-span-3"
                                                    placeholder="kunci_unik"
                                                    aria-label="Kunci persyaratan"
                                                    value={item.key}
                                                    onChange={(e) =>
                                                        setReqItems((prev) =>
                                                            prev.map((r, i) =>
                                                                i === idx
                                                                    ? {
                                                                          ...r,
                                                                          key: e
                                                                              .target
                                                                              .value,
                                                                      }
                                                                    : r,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <Input
                                                    className="sm:col-span-4"
                                                    placeholder="Label tampil"
                                                    aria-label="Label persyaratan"
                                                    value={item.label}
                                                    onChange={(e) =>
                                                        setReqItems((prev) =>
                                                            prev.map((r, i) =>
                                                                i === idx
                                                                    ? {
                                                                          ...r,
                                                                          label: e
                                                                              .target
                                                                              .value,
                                                                      }
                                                                    : r,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <div className="sm:col-span-2">
                                                    <Select
                                                        value={item.type}
                                                        onValueChange={(v) =>
                                                            setReqItems(
                                                                (prev) =>
                                                                    prev.map(
                                                                        (
                                                                            r,
                                                                            i,
                                                                        ) =>
                                                                            i ===
                                                                            idx
                                                                                ? {
                                                                                      ...r,
                                                                                      type: v as
                                                                                          | 'text'
                                                                                          | 'file',
                                                                                  }
                                                                                : r,
                                                                    ),
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger aria-label="Jenis persyaratan">
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="text">
                                                                Ketik
                                                            </SelectItem>
                                                            <SelectItem value="file">
                                                                Berkas
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                                <label className="flex items-center gap-1.5 text-xs sm:col-span-2">
                                                    <Checkbox
                                                        checked={
                                                            item.is_required
                                                        }
                                                        onCheckedChange={(c) =>
                                                            setReqItems(
                                                                (prev) =>
                                                                    prev.map(
                                                                        (
                                                                            r,
                                                                            i,
                                                                        ) =>
                                                                            i ===
                                                                            idx
                                                                                ? {
                                                                                      ...r,
                                                                                      is_required:
                                                                                          Boolean(
                                                                                              c,
                                                                                          ),
                                                                                  }
                                                                                : r,
                                                                    ),
                                                            )
                                                        }
                                                    />
                                                    Wajib
                                                </label>
                                                <div className="flex justify-end sm:col-span-1">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label="Hapus butir"
                                                        onClick={() =>
                                                            setReqItems(
                                                                (prev) =>
                                                                    prev.filter(
                                                                        (
                                                                            _,
                                                                            i,
                                                                        ) =>
                                                                            i !==
                                                                            idx,
                                                                    ),
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                                <InputError
                                    message={
                                        (
                                            reqForm.errors as Record<
                                                string,
                                                string
                                            >
                                        ).items
                                    }
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={
                                        reqForm.processing ||
                                        reqItems.length === 0
                                    }
                                >
                                    <Save className="size-3.5" />
                                    Simpan persyaratan
                                </Button>
                            </form>
                        </>
                    ) : null}
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
