import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type RequirementTextItem = {
    key: string;
    label: string;
    required: boolean;
    help_text?: string | null;
};

const GROUPS: { title: string; match: RegExp }[] = [
    { title: 'Data ayah', match: /ayah/ },
    { title: 'Data ibu', match: /(^|_)ibu/ },
    { title: 'Wali dan kontak', match: /wali|orangtua|kontak/ },
];
const STUDENT = 'Data calon siswa';

/** Isian persyaratan dikelompokkan agar daftar panjang mudah diikuti. */
export function RequirementFields({
    idPrefix,
    items,
    answers,
    disabled,
    onChange,
}: {
    idPrefix: string;
    items: RequirementTextItem[];
    answers: Record<string, string>;
    disabled: boolean;
    onChange: (answers: Record<string, string>) => void;
}) {
    const groupOf = (key: string): string =>
        GROUPS.find((g) => g.match.test(key))?.title ?? STUDENT;
    const groups = [STUDENT, ...GROUPS.map((g) => g.title)]
        .map((title) => ({
            title,
            items: items.filter((i) => groupOf(i.key) === title),
        }))
        .filter((g) => g.items.length > 0);

    return (
        <div className="space-y-6">
            {groups.map((group) => (
                <fieldset key={group.title} className="space-y-3">
                    <legend className="mb-3 text-sm font-semibold">
                        {group.title}
                    </legend>
                    {group.items.map((item) => (
                        <div key={item.key} className="grid gap-1.5">
                            <Label htmlFor={`${idPrefix}-${item.key}`}>
                                <span>
                                    {item.label}
                                    {item.required ? (
                                        <span className="text-destructive">
                                            {' '}
                                            *
                                        </span>
                                    ) : null}
                                </span>
                            </Label>
                            <Input
                                id={`${idPrefix}-${item.key}`}
                                value={answers[item.key] ?? ''}
                                disabled={disabled}
                                onChange={(e) =>
                                    onChange({
                                        ...answers,
                                        [item.key]: e.target.value,
                                    })
                                }
                            />
                            {item.help_text ? (
                                <p className="text-xs text-muted-foreground">
                                    {item.help_text}
                                </p>
                            ) : null}
                        </div>
                    ))}
                </fieldset>
            ))}
        </div>
    );
}
