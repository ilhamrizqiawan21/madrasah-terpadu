import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import { Field, Panel } from '@/components/ppdb/wave/panel';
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

const FIELDS = [
    ['entrance_fee', 'Nominal umum (Rp)', undefined],
    ['entrance_fee_male', 'Khusus laki-laki (Rp)', 'Sama dengan nominal umum'],
    [
        'entrance_fee_female',
        'Khusus perempuan (Rp)',
        'Sama dengan nominal umum',
    ],
] as const;

export type SppOption = { id: number; name: string; amount: number };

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
    const form = useForm({
        spp_fee_type_id:
            wave.spp_fee_type_id === null ? '' : String(wave.spp_fee_type_id),
        entrance_fee: wave.entrance_fee ? String(wave.entrance_fee) : '',
        entrance_fee_male: wave.entrance_fee_male
            ? String(wave.entrance_fee_male)
            : '',
        entrance_fee_female: wave.entrance_fee_female
            ? String(wave.entrance_fee_female)
            : '',
    });
    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            spp_fee_type_id: data.spp_fee_type_id || null,
        }));
        form.put(
            PpdbSelectionSessionController.configureEntranceFee.url(wave.id),
            { preserveScroll: true },
        );
    };

    return (
        <form onSubmit={submit}>
            <Panel
                title="Tagihan daftar ulang"
                description={
                    locked
                        ? 'Tidak bisa diubah karena tagihan sudah terbit saat hasil diumumkan.'
                        : 'Ditagihkan otomatis ke pendaftar yang lulus saat hasil diumumkan, dibayar lunas paling lambat satu bulan.'
                }
                footer={
                    locked ? undefined : (
                        <Button type="submit" disabled={form.processing}>
                            Simpan tarif
                        </Button>
                    )
                }
            >
                <div className="grid gap-4 sm:grid-cols-3">
                    {FIELDS.map(([key, label, placeholder]) => (
                        <Field
                            key={key}
                            id={`w-${key}`}
                            label={label}
                            error={form.errors[key]}
                        >
                            <Input
                                id={`w-${key}`}
                                type="number"
                                inputMode="numeric"
                                min={1}
                                required={key === 'entrance_fee'}
                                placeholder={placeholder}
                                disabled={locked}
                                value={form.data[key]}
                                onChange={(e) =>
                                    form.setData(key, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                </div>
                <Field
                    id="w-spp_fee_type_id"
                    label="Jenis SPP bulan pertama"
                    error={form.errors.spp_fee_type_id}
                >
                    {locked ? (
                        <p className="text-sm">
                            {selectedSppName ?? 'Tanpa SPP bulan pertama'}
                        </p>
                    ) : (
                        <Select
                            value={form.data.spp_fee_type_id || 'none'}
                            onValueChange={(value) =>
                                form.setData(
                                    'spp_fee_type_id',
                                    value === 'none' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                id="w-spp_fee_type_id"
                                className="w-full sm:max-w-sm"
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
                                        {fee.name} · {formatRupiah(fee.amount)}
                                    </SelectItem>
                                ))}
                                {wave.spp_fee_type_id !== null &&
                                    !sppTypes.some(
                                        (fee) =>
                                            fee.id === wave.spp_fee_type_id,
                                    ) && (
                                        <SelectItem
                                            value={String(wave.spp_fee_type_id)}
                                            disabled
                                        >
                                            {selectedSppName} · Tarif tidak
                                            tersedia
                                        </SelectItem>
                                    )}
                            </SelectContent>
                        </Select>
                    )}
                </Field>
            </Panel>
        </form>
    );
}
