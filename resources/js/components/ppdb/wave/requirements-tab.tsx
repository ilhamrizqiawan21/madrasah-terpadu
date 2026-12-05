import { useForm } from '@inertiajs/react';
import { ListChecks, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import PpdbRequirementController from '@/actions/App/Http/Controllers/Admin/PpdbRequirementController';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/input-error';
import { Panel } from '@/components/ppdb/wave/panel';
import type { WaveDetail, WaveRequirement } from '@/components/ppdb/wave/types';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';

type Item = Omit<WaveRequirement, 'help_text'> & { help_text: string };

const GROUPS = [
    {
        type: 'text',
        title: 'Data yang diisi',
        add: 'Tambah isian',
        placeholder: 'Contoh: Nomor Kartu Keluarga',
    },
    {
        type: 'file',
        title: 'Berkas yang diunggah',
        add: 'Tambah berkas',
        placeholder: 'Contoh: Akta kelahiran',
    },
] as const;

const toItems = (list: WaveRequirement[]): Item[] =>
    list.map(({ key, label, type, is_required, help_text }) => ({
        key,
        label,
        type,
        is_required,
        help_text: help_text ?? '',
    }));

/** Kunci internal dibuat dari nama persyaratan; panitia tidak perlu mengisinya. */
function withKeys(items: Item[]): Item[] {
    const used = new Set(items.map((i) => i.key).filter(Boolean));

    return items.map((item) => {
        if (item.key) {
            return item;
        }
        const base =
            item.label
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '_')
                .replace(/^_+|_+$/g, '')
                .slice(0, 56) || 'persyaratan';
        let key = base;
        for (let n = 2; used.has(key); n++) {
            key = `${base}_${n}`;
        }
        used.add(key);

        return { ...item, key };
    });
}

export function RequirementsTab({ wave }: { wave: WaveDetail }) {
    const form = useForm<{ items: Item[] }>({
        items: toItems(wave.requirement_definitions),
    });
    const { items } = form.data;
    const setItems = (next: Item[]): void => form.setData('items', next);
    const patch = (index: number, change: Partial<Item>): void =>
        setItems(items.map((r, i) => (i === index ? { ...r, ...change } : r)));
    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.transform((d) => ({ items: withKeys(d.items) }));
        form.put(PpdbRequirementController.updateDefinitions.url(wave.id), {
            preserveScroll: true,
        });
    };
    const errors = form.errors as Record<string, string>;

    return (
        <form onSubmit={submit} className="space-y-4">
            {items.length === 0 && wave.requirement_preset.length > 0 ? (
                <EmptyState
                    icon={ListChecks}
                    title="Belum ada persyaratan"
                    description={`Mulai dari daftar baku ${wave.unit}, lalu sesuaikan.`}
                    action={
                        <Button
                            type="button"
                            onClick={() =>
                                setItems(toItems(wave.requirement_preset))
                            }
                        >
                            Pakai daftar baku {wave.unit}
                        </Button>
                    }
                />
            ) : null}

            {GROUPS.map((group) => (
                <Panel
                    key={group.type}
                    title={group.title}
                    description="Dilengkapi pendaftar setelah uang pangkal lunas."
                    action={
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                setItems([
                                    ...items,
                                    {
                                        key: '',
                                        label: '',
                                        type: group.type,
                                        is_required: true,
                                        help_text: '',
                                    },
                                ])
                            }
                        >
                            <Plus className="size-4" />
                            {group.add}
                        </Button>
                    }
                >
                    <ul className="space-y-2">
                        {items.map((item, index) =>
                            item.type === group.type ? (
                                <li key={index}>
                                    <div className="flex items-center gap-3">
                                        <Input
                                            aria-label={`Nama ${group.type === 'file' ? 'berkas' : 'isian'}`}
                                            placeholder={group.placeholder}
                                            required
                                            maxLength={120}
                                            value={item.label}
                                            onChange={(e) =>
                                                patch(index, {
                                                    label: e.target.value,
                                                })
                                            }
                                        />
                                        <label className="flex shrink-0 items-center gap-1.5 text-sm">
                                            <Checkbox
                                                checked={item.is_required}
                                                onCheckedChange={(c) =>
                                                    patch(index, {
                                                        is_required: c === true,
                                                    })
                                                }
                                            />
                                            Wajib
                                        </label>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Hapus ${item.label || 'persyaratan'}`}
                                            onClick={() =>
                                                setItems(
                                                    items.filter(
                                                        (_, i) => i !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4 text-destructive" />
                                        </Button>
                                    </div>
                                    <InputError
                                        message={
                                            errors[`items.${index}.label`] ??
                                            errors[`items.${index}.key`]
                                        }
                                    />
                                </li>
                            ) : null,
                        )}
                    </ul>
                    {items.some((i) => i.type === group.type) ? null : (
                        <p className="text-sm text-muted-foreground">
                            Belum ada.
                        </p>
                    )}
                </Panel>
            ))}

            <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-end gap-3 border-t border-border bg-background py-3">
                <InputError message={errors.items} />
                {form.isDirty ? (
                    <span className="text-sm text-muted-foreground">
                        Ada perubahan yang belum disimpan
                    </span>
                ) : null}
                <Button
                    type="submit"
                    disabled={form.processing || items.length === 0}
                >
                    Simpan persyaratan
                </Button>
            </div>
        </form>
    );
}
