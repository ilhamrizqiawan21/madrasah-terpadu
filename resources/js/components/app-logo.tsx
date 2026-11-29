import { usePage } from '@inertiajs/react';
import type { Branding } from '@/types';

export default function AppLogo() {
    const { name, branding } = usePage<{
        name: string;
        branding?: Branding;
    }>().props;

    return (
        <>
            <img
                src={branding?.logoUrl ?? '/logo.png'}
                alt=""
                className="size-8 shrink-0 rounded-md bg-card object-contain p-0.5"
            />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {branding?.appName || name}
                </span>
            </div>
        </>
    );
}
