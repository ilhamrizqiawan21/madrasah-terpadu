import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import { Field, Panel } from '@/components/ppdb/wave/panel';
import type { WaveDetail } from '@/components/ppdb/wave/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const FIELDS = [
    ['entrance_fee', 'Nominal umum (Rp)', undefined],
    ['entrance_fee_male', 'Khusus laki-laki (Rp)', 'Sama dengan nominal umum'],
    [
        'entrance_fee_female',
        'Khusus perempuan (Rp)',
        'Sama dengan nominal umum',
    ],
] as const;

export function FeeTab({ wave }: { wave: WaveDetail }) {
    const locked = wave.announced_at !== null;
    const form = useForm({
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
        form.put(
            PpdbSelectionSessionController.configureEntranceFee.url(wave.id),
            { preserveScroll: true },
        );
    };

    return (
        <form onSubmit={submit}>
            <Panel
                title="Uang pangkal"
                description={
                    locked
                        ? 'Tidak bisa diubah karena tagihan sudah terbit saat hasil diumumkan.'
                        : 'Ditagihkan otomatis ke pendaftar yang lulus saat hasil diumumkan, dibayar lunas paling lambat satu bulan.'
                }
                footer={
                    locked ? undefined : (
                        <Button type="submit" disabled={form.processing}>
                            Simpan uang pangkal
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
            </Panel>
        </form>
    );
}
