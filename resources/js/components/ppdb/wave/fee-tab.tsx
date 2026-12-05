import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import InputError from '@/components/input-error';
import { Panel } from '@/components/ppdb/wave/panel';
import type { WaveDetail } from '@/components/ppdb/wave/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';

export type SppOption = { id: number; name: string; amount: number };

type Gender = 'L' | 'P';
type Line = { name: string; amount: string };

const GENDERS: { value: Gender; label: string }[] = [
    { value: 'L', label: 'Putra (laki-laki)' },
    { value: 'P', label: 'Putri (perempuan)' },
];
const MAX_LINES = 20;

const digits = (value: string): string => value.replace(/\D/g, '').slice(0, 10);
const grouped = (value: string): string =>
    value === '' ? '' : new Intl.NumberFormat('id-ID').format(Number(value));
const toNumber = (value: string): number => Number(value || 0);

/** Gelombang lama tanpa rincian: satu baris "Uang pangkal" dari nominal per kelamin. */
function initialLines(wave: WaveDetail, gender: Gender): Line[] {
    const saved = wave.entrance_components?.[gender];
    if (saved && saved.length > 0) {
        return saved.map((l) => ({ name: l.name, amount: String(l.amount) }));
    }
    const amount =
        (gender === 'L' ? wave.entrance_fee_male : wave.entrance_fee_female) ??
        wave.entrance_fee;

    return [{ name: 'Uang pangkal', amount: amount ? String(amount) : '' }];
}

export function FeeTab({
    wave,
    sppTypes,
    selectedSppName,
}: {
    wave: WaveDetail;
    sppTypes: SppOption[];
    selectedSppName: string | null;
}) {
    const locked = wave.announced_at !== null;
    const [gender, setGender] = useState<Gender>('L');
    const tariff = (id: string): number | undefined =>
        sppTypes.find((fee) => String(fee.id) === id)?.amount;
    const form = useForm({
        components: {
            L: initialLines(wave, 'L'),
            P: initialLines(wave, 'P'),
        },
        spp_fee_type_id:
            wave.spp_fee_type_id === null ? '' : String(wave.spp_fee_type_id),
        spp_amount:
            wave.spp_amount !== null
                ? String(wave.spp_amount)
                : wave.spp_fee_type_id !== null
                  ? String(tariff(String(wave.spp_fee_type_id)) ?? '')
                  : '',
    });
    const lines = form.data.components[gender];
    const sppMonth = wave.spp_period
        ? new Intl.DateTimeFormat('id-ID', {
              month: 'long',
              year: 'numeric',
              timeZone: 'UTC',
          }).format(new Date(`${wave.spp_period}T12:00:00Z`))
        : 'bulan pertama';
    const hasSpp = form.data.spp_fee_type_id !== '';
    const sppLabel = `SPP ${sppMonth}`;
    const total =
        lines.reduce((sum, l) => sum + toNumber(l.amount), 0) +
        (hasSpp ? toNumber(form.data.spp_amount) : 0);

    const setLines = (next: Line[]): void =>
        form.setData('components', {
            ...form.data.components,
            [gender]: next,
        });
    const updateLine = (index: number, patch: Partial<Line>): void =>
        setLines(lines.map((l, i) => (i === index ? { ...l, ...patch } : l)));
    const addLine = (): void => {
        setLines([...lines, { name: '', amount: '' }]);
        requestAnimationFrame(() =>
            document
                .getElementById(`fee-${gender}-${lines.length}-name`)
                ?.focus(),
        );
    };
    const removeLine = (index: number): void =>
        setLines(lines.filter((_, i) => i !== index));
    const copyFromMale = (): void =>
        form.setData('components', {
            ...form.data.components,
            P: form.data.components.L.map((l) => ({ ...l })),
        });

    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.transform((data) => {
            const clean = (list: Line[]) =>
                list.map((l) => ({
                    name: l.name.trim(),
                    amount: toNumber(l.amount),
                }));

            return {
                components: {
                    L: clean(data.components.L),
                    P: clean(data.components.P),
                },
                spp_fee_type_id: data.spp_fee_type_id || null,
                spp_amount:
                    data.spp_fee_type_id && data.spp_amount
                        ? toNumber(data.spp_amount)
                        : null,
            };
        });
        form.put(
            PpdbSelectionSessionController.configureEntranceFee.url(wave.id),
            { preserveScroll: true },
        );
    };

    const errors = form.errors as Record<string, string | undefined>;
    const otherHasErrors = Object.keys(errors).some((key) =>
        key.startsWith(`components.${gender === 'L' ? 'P' : 'L'}`),
    );

    return (
        <form onSubmit={submit}>
            <Panel
                title="Uang pangkal & SPP"
                description={
                    locked
                        ? 'Tidak bisa diubah karena tagihan sudah terbit saat hasil diumumkan.'
                        : 'Ditagihkan ke pendaftar yang lulus saat hasil diumumkan, lunas paling lambat satu bulan. Komponen bisa ditambah, diubah, atau dihapus.'
                }
                footer={
                    locked ? undefined : (
                        <Button type="submit" disabled={form.processing}>
                            Simpan pengaturan
                        </Button>
                    )
                }
            >
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border border-primary/20 bg-primary/5 px-4 py-3">
                        <span
                            id="fee-gender-label"
                            className="text-sm font-semibold"
                        >
                            Rincian untuk
                        </span>
                        <div
                            role="radiogroup"
                            aria-labelledby="fee-gender-label"
                            className="flex flex-wrap gap-x-6 gap-y-2"
                        >
                            {GENDERS.map((g) => (
                                <label
                                    key={g.value}
                                    className="flex cursor-pointer items-center gap-2 text-sm"
                                >
                                    <input
                                        type="radio"
                                        name="fee-gender"
                                        value={g.value}
                                        checked={gender === g.value}
                                        onChange={() => setGender(g.value)}
                                        className="size-4 accent-primary"
                                    />
                                    {g.label}
                                    <span className="text-muted-foreground tabular-nums">
                                        ·{' '}
                                        {formatRupiah(
                                            form.data.components[
                                                g.value
                                            ].reduce(
                                                (sum, l) =>
                                                    sum + toNumber(l.amount),
                                                0,
                                            ),
                                        )}
                                    </span>
                                </label>
                            ))}
                        </div>
                        {!locked && gender === 'P' && (
                            <Button
                                type="button"
                                variant="link"
                                size="sm"
                                className="h-auto px-0 sm:ml-auto"
                                onClick={copyFromMale}
                            >
                                Samakan dengan putra
                            </Button>
                        )}
                    </div>
                    {otherHasErrors && (
                        <p className="text-sm text-destructive">
                            Ada isian yang belum benar pada rincian{' '}
                            {gender === 'L' ? 'putri' : 'putra'}.
                        </p>
                    )}

                    <div className="flex items-center justify-between gap-3">
                        <h3 className="text-sm font-semibold">
                            Komponen pembayaran
                        </h3>
                        {!locked && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addLine}
                                disabled={lines.length >= MAX_LINES}
                            >
                                <Plus />
                                Tambah komponen
                            </Button>
                        )}
                    </div>

                    <div className="overflow-hidden rounded-lg border border-border">
                        <div
                            aria-hidden
                            className="hidden grid-cols-[2.5rem_minmax(0,1fr)_13rem_3rem] gap-3 bg-muted px-3 py-2 text-xs font-medium text-muted-foreground sm:grid"
                        >
                            <span className="text-center">No.</span>
                            <span>Nama komponen</span>
                            <span>Nominal (Rp)</span>
                            <span className="text-center">Aksi</span>
                        </div>
                        <ol className="divide-y divide-border">
                            {lines.map((line, i) => (
                                <li
                                    key={i}
                                    className="grid grid-cols-[2rem_minmax(0,1fr)_2.5rem] items-start gap-x-3 gap-y-2 px-3 py-2.5 sm:grid-cols-[2.5rem_minmax(0,1fr)_13rem_3rem] sm:items-center"
                                >
                                    <span className="pt-2 text-center text-sm text-muted-foreground tabular-nums sm:pt-0">
                                        {i + 1}.
                                    </span>
                                    <div className="min-w-0">
                                        <Input
                                            id={`fee-${gender}-${i}-name`}
                                            aria-label={`Nama komponen ${i + 1}`}
                                            value={line.name}
                                            maxLength={100}
                                            disabled={locked}
                                            placeholder="Mis. Uang seragam"
                                            onChange={(e) =>
                                                updateLine(i, {
                                                    name: e.target.value,
                                                })
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `components.${gender}.${i}.name`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="col-start-2 row-start-2 sm:col-start-auto sm:row-start-auto">
                                        <MoneyField
                                            id={`fee-${gender}-${i}-amount`}
                                            label={`Nominal komponen ${i + 1}`}
                                            value={line.amount}
                                            disabled={locked}
                                            onChange={(amount) =>
                                                updateLine(i, { amount })
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `components.${gender}.${i}.amount`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="col-start-3 row-start-1 flex justify-center sm:col-start-auto sm:row-start-auto">
                                        {!locked && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                className="size-9 text-destructive hover:text-destructive"
                                                aria-label={`Hapus ${line.name || `komponen ${i + 1}`}`}
                                                title="Hapus komponen"
                                                disabled={lines.length === 1}
                                                onClick={() => removeLine(i)}
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                            <li className="grid grid-cols-[2rem_minmax(0,1fr)_2.5rem] items-start gap-x-3 gap-y-2 bg-muted/40 px-3 py-2.5 sm:grid-cols-[2.5rem_minmax(0,1fr)_13rem_3rem] sm:items-center">
                                <span className="pt-2 text-center text-sm text-muted-foreground tabular-nums sm:pt-0">
                                    {lines.length + 1}.
                                </span>
                                <div className="min-w-0 space-y-1">
                                    {locked ? (
                                        <p className="py-2 text-sm">
                                            {hasSpp
                                                ? `${sppLabel} · ${selectedSppName ?? ''}`
                                                : 'Tanpa SPP bulan pertama'}
                                        </p>
                                    ) : (
                                        <Select
                                            value={
                                                form.data.spp_fee_type_id ||
                                                'none'
                                            }
                                            onValueChange={(value) => {
                                                const id =
                                                    value === 'none'
                                                        ? ''
                                                        : value;
                                                form.setData({
                                                    ...form.data,
                                                    spp_fee_type_id: id,
                                                    spp_amount:
                                                        id === ''
                                                            ? ''
                                                            : String(
                                                                  tariff(id) ??
                                                                      '',
                                                              ),
                                                });
                                            }}
                                        >
                                            <SelectTrigger
                                                aria-label={`Jenis ${sppLabel}`}
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="none">
                                                    Tanpa SPP bulan pertama
                                                </SelectItem>
                                                {sppTypes.map((fee) => (
                                                    <SelectItem
                                                        key={fee.id}
                                                        value={String(fee.id)}
                                                    >
                                                        {sppLabel} · {fee.name}
                                                    </SelectItem>
                                                ))}
                                                {wave.spp_fee_type_id !==
                                                    null &&
                                                    !sppTypes.some(
                                                        (fee) =>
                                                            fee.id ===
                                                            wave.spp_fee_type_id,
                                                    ) && (
                                                        <SelectItem
                                                            value={String(
                                                                wave.spp_fee_type_id,
                                                            )}
                                                            disabled
                                                        >
                                                            {selectedSppName} ·
                                                            Tarif tidak tersedia
                                                        </SelectItem>
                                                    )}
                                            </SelectContent>
                                        </Select>
                                    )}
                                    <InputError
                                        message={errors.spp_fee_type_id}
                                    />
                                </div>
                                <div className="col-start-2 row-start-2 sm:col-start-auto sm:row-start-auto">
                                    {hasSpp && (
                                        <MoneyField
                                            id="fee-spp-amount"
                                            label={`Nominal ${sppLabel}`}
                                            value={form.data.spp_amount}
                                            disabled={locked}
                                            onChange={(amount) =>
                                                form.setData(
                                                    'spp_amount',
                                                    amount,
                                                )
                                            }
                                        />
                                    )}
                                    <InputError message={errors.spp_amount} />
                                </div>
                                <span aria-hidden />
                            </li>
                        </ol>
                    </div>
                    <InputError message={errors[`components.${gender}`]} />

                    <div className="flex flex-col gap-1 rounded-lg bg-primary/10 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <span className="text-sm font-semibold text-primary">
                            Total uang pangkal
                            {hasSpp ? ` + ${sppLabel}` : ''} ·{' '}
                            {gender === 'L' ? 'putra' : 'putri'}
                        </span>
                        <span className="text-xl font-bold tabular-nums">
                            {formatRupiah(total)}
                        </span>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Semua komponen dicatat ke satu pos kas Uang Pangkal
                        PPDB. SPP dicatat ke pos jenis SPP yang dipilih dan
                        menjadi tagihan SPP {sppMonth} yang sudah lunas.
                    </p>
                </div>
            </Panel>
        </form>
    );
}

function MoneyField({
    id,
    label,
    value,
    disabled,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <div
            className={cn(
                'flex h-9 overflow-hidden rounded-md border border-input bg-card shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50',
                disabled && 'opacity-50',
            )}
        >
            <span className="flex items-center border-r border-input bg-muted px-2.5 text-sm text-muted-foreground">
                Rp
            </span>
            <input
                id={id}
                aria-label={label}
                inputMode="numeric"
                autoComplete="off"
                disabled={disabled}
                value={grouped(value)}
                onChange={(e) => onChange(digits(e.target.value))}
                className="w-full min-w-0 bg-transparent px-2.5 text-right text-sm tabular-nums outline-none"
            />
        </div>
    );
}
