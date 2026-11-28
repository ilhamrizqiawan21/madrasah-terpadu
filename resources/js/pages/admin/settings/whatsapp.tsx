import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import SystemSettingController from '@/actions/App/Http/Controllers/Admin/SystemSettingController';
import { SettingsShell } from '@/components/app/settings-shell';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Props = {
    whatsapp: {
        enabled: boolean;
        provider: string;
        endpoint: string;
    };
};

export default function WhatsappSettings({ whatsapp }: Props) {
    const form = useForm({
        enabled: whatsapp.enabled,
        provider: whatsapp.provider,
        endpoint: whatsapp.endpoint,
    });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        form.put(SystemSettingController.updateWhatsapp.url(), {
            preserveScroll: true,
        });
    };

    return (
        <SettingsShell
            title="WhatsApp Gateway"
            description="Konfigurasi penyedia notifikasi WhatsApp cadangan untuk wali siswa. Token API disimpan di server."
        >
            <Head title="WhatsApp" />

            <form
                onSubmit={submit}
                className="space-y-5 rounded-lg border bg-card p-5"
            >
                <div className="flex items-center justify-between gap-4 border-b pb-4">
                    <div>
                        <Label htmlFor="wa-enabled" className="text-sm">
                            Aktifkan pengiriman WhatsApp
                        </Label>
                        <p className="text-xs text-muted-foreground">
                            Digunakan sebagai jalur cadangan selain notifikasi
                            PWA.
                        </p>
                    </div>
                    <Checkbox
                        id="wa-enabled"
                        checked={form.data.enabled}
                        onCheckedChange={(checked) =>
                            form.setData('enabled', Boolean(checked))
                        }
                    />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="wa-provider">Penyedia Gateway</Label>
                    <Select
                        value={form.data.provider}
                        onValueChange={(value) =>
                            form.setData('provider', value)
                        }
                    >
                        <SelectTrigger id="wa-provider">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="fonnte">Fonnte</SelectItem>
                            <SelectItem value="wablas">Wablas</SelectItem>
                            <SelectItem value="meta_cloud">
                                Meta Cloud API
                            </SelectItem>
                            <SelectItem value="custom">Custom HTTP</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.provider} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="wa-endpoint">
                        URL Endpoint API (opsional)
                    </Label>
                    <Input
                        id="wa-endpoint"
                        type="url"
                        value={form.data.endpoint}
                        onChange={(e) =>
                            form.setData('endpoint', e.target.value)
                        }
                        placeholder="https://api.fonnte.com/send"
                    />
                    <InputError message={form.errors.endpoint} />
                </div>

                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        Simpan Pengaturan
                    </Button>
                </div>
            </form>
        </SettingsShell>
    );
}

WhatsappSettings.layout = (page: ReactNode) => page;
