import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import PibController from '@/actions/App/Http/Controllers/Admin/PibController';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
import { RowActions } from '@/components/app/row-actions';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

type MaterialNode = {
    id: number;
    name: string;
    weight: number;
    scored: boolean;
};
type SubchapterNode = {
    id: number;
    name: string;
    materials: MaterialNode[];
    scored: boolean;
};
export type PibChapterNode = {
    id: number;
    name: string;
    subchapters: SubchapterNode[];
    scored: boolean;
};

type NodeKind = 'chapter' | 'subchapter' | 'material';

type Editing = {
    kind: NodeKind;
    id: number;
    name: string;
    weight: string;
};

const KIND_LABEL: Record<NodeKind, string> = {
    chapter: 'bab',
    subchapter: 'subbab',
    material: 'materi',
};

const BLOCK_REASON: Record<NodeKind, string> = {
    chapter: 'Ada materi di bab ini yang sudah dinilai.',
    subchapter: 'Ada materi di subbab ini yang sudah dinilai.',
    material: 'Materi ini sudah dinilai.',
};

const urls = {
    chapter: {
        update: (id: number) => PibController.updateChapter.url(id),
        destroy: (id: number) => PibController.destroyChapter.url(id),
    },
    subchapter: {
        update: (id: number) => PibController.updateSubchapter.url(id),
        destroy: (id: number) => PibController.destroySubchapter.url(id),
    },
    material: {
        update: (id: number) => PibController.updateMaterial.url(id),
        destroy: (id: number) => PibController.destroyMaterial.url(id),
    },
};

/**
 * Pohon kurikulum PIB dengan Ubah/Hapus per node (ADR-083).
 * Hapus terkunci bila ada materi bernilai di bawahnya.
 */
export function PibCurriculumSheet({
    open,
    onOpenChange,
    chapters,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    chapters: PibChapterNode[];
}) {
    const [editing, setEditing] = useState<Editing | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    function startEdit(kind: NodeKind, id: number, name: string, weight = 1) {
        setErrors({});
        setEditing({ kind, id, name, weight: String(weight) });
    }

    function submitEdit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (!editing) {
            return;
        }
        router.put(
            urls[editing.kind].update(editing.id),
            editing.kind === 'material'
                ? { name: editing.name, weight: Number(editing.weight) }
                : { name: editing.name },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setEditing(null),
                onError: (errs) => setErrors(errs),
            },
        );
    }

    function remove(kind: NodeKind, id: number) {
        router.delete(urls[kind].destroy(id), {
            preserveScroll: true,
            onError: (errs) => {
                toast.error(
                    Object.values(errs)[0] ??
                        `Data ${KIND_LABEL[kind]} gagal dihapus.`,
                );
            },
        });
    }

    function actions(
        kind: NodeKind,
        node: { id: number; name: string; scored: boolean },
        weight?: number,
        childNote?: string,
    ) {
        return (
            <RowActions
                itemName={`${KIND_LABEL[kind]} ${node.name}`}
                onEdit={() => startEdit(kind, node.id, node.name, weight)}
                onDelete={() => remove(kind, node.id)}
                deleteTitle={`Hapus ${KIND_LABEL[kind]} PIB?`}
                deleteDescription={`"${node.name}" akan dihapus permanen${childNote ?? ''}.`}
                deleteDisabledReason={node.scored ? BLOCK_REASON[kind] : null}
            />
        );
    }

    return (
        <>
            <Sheet open={open} onOpenChange={onOpenChange}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>Kurikulum PIB</SheetTitle>
                        <SheetDescription>
                            Ubah nama dan bobot, atau hapus bab, subbab, dan
                            materi yang belum dinilai.
                        </SheetDescription>
                    </SheetHeader>

                    <div className="px-4 pb-6">
                        {chapters.length === 0 ? (
                            <EmptyState
                                title="Belum ada bab PIB"
                                description="Tambahkan bab lewat tombol Tambah bab."
                            />
                        ) : (
                            <ul className="divide-y divide-border rounded-lg border border-border">
                                {chapters.map((chapter) => (
                                    <li key={chapter.id} className="py-1">
                                        <div className="flex items-center justify-between gap-2 px-3 py-1.5">
                                            <span className="font-medium text-foreground">
                                                {chapter.name}
                                            </span>
                                            {actions(
                                                'chapter',
                                                chapter,
                                                undefined,
                                                ' beserta subbab dan materinya',
                                            )}
                                        </div>
                                        <ul>
                                            {chapter.subchapters.map((sub) => (
                                                <li key={sub.id}>
                                                    <div className="flex items-center justify-between gap-2 py-1 pr-3 pl-6">
                                                        <span className="text-sm text-foreground">
                                                            {sub.name}
                                                        </span>
                                                        {actions(
                                                            'subchapter',
                                                            sub,
                                                            undefined,
                                                            ' beserta materinya',
                                                        )}
                                                    </div>
                                                    <ul>
                                                        {sub.materials.map(
                                                            (m) => (
                                                                <li
                                                                    key={m.id}
                                                                    className="flex items-center justify-between gap-2 py-1 pr-3 pl-10"
                                                                >
                                                                    <span className="text-sm text-muted-foreground">
                                                                        {m.name}
                                                                        <span className="ml-1.5 text-xs tabular-nums">
                                                                            ·
                                                                            bobot{' '}
                                                                            {Number(
                                                                                m.weight,
                                                                            )}
                                                                        </span>
                                                                    </span>
                                                                    {actions(
                                                                        'material',
                                                                        m,
                                                                        Number(
                                                                            m.weight,
                                                                        ),
                                                                    )}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </li>
                                            ))}
                                        </ul>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </SheetContent>
            </Sheet>

            <FormDialog
                open={editing !== null}
                onOpenChange={(o) => !o && setEditing(null)}
                title={editing ? `Ubah ${KIND_LABEL[editing.kind]} PIB` : ''}
                onSubmit={submitEdit}
                processing={processing}
            >
                {editing && (
                    <div className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="pib-edit-name">Nama</Label>
                            <Input
                                id="pib-edit-name"
                                value={editing.name}
                                maxLength={150}
                                onChange={(e) =>
                                    setEditing({
                                        ...editing,
                                        name: e.target.value,
                                    })
                                }
                                required
                            />
                            <InputError message={errors.name} />
                        </div>
                        {editing.kind === 'material' && (
                            <div className="space-y-2">
                                <Label htmlFor="pib-edit-weight">Bobot</Label>
                                <Input
                                    id="pib-edit-weight"
                                    type="number"
                                    min={0.1}
                                    max={100}
                                    step={0.1}
                                    value={editing.weight}
                                    onChange={(e) =>
                                        setEditing({
                                            ...editing,
                                            weight: e.target.value,
                                        })
                                    }
                                    required
                                />
                                <InputError message={errors.weight} />
                            </div>
                        )}
                    </div>
                )}
            </FormDialog>
        </>
    );
}
