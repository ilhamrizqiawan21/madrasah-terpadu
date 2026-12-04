import { usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    BookOpen,
    CalendarCheck,
    ChartColumn,
    ClipboardCheck,
    Globe,
    GraduationCap,
    HeartHandshake,
    Inbox,
    Landmark,
    LifeBuoy,
    MonitorPlay,
    MoonStar,
    Package,
    Settings,
    Store,
    UserPlus,
    Users,
    Wallet,
} from 'lucide-react';
import type { Accent } from '@/components/app/accent';
import type { StaffNavGroup } from '@/types';

export const groupIcons: Record<string, LucideIcon> = {
    'user-plus': UserPlus,
    users: Users,
    'graduation-cap': GraduationCap,
    'monitor-play': MonitorPlay,
    landmark: Landmark,
    'life-buoy': LifeBuoy,
    globe: Globe,
    'book-open': BookOpen,
    'calendar-check': CalendarCheck,
    'heart-handshake': HeartHandshake,
    'moon-star': MoonStar,
    'clipboard-check': ClipboardCheck,
    wallet: Wallet,
    store: Store,
    package: Package,
    inbox: Inbox,
    'chart-column': ChartColumn,
    settings: Settings,
};

const resolveNavPath = (path: string): string => {
    if (/^\/admin\/ujian\/daftar\/\d+\/soal(\/|$)/.test(path)) {
        return '/admin/ujian/bank-soal';
    }
    if (/^\/admin\/ujian\/daftar\/\d+\/monitor(\/|$)/.test(path)) {
        return '/admin/ujian/pantau';
    }
    if (/^\/admin\/ujian\/daftar\/\d+\/(hasil|essay)(\/|$)/.test(path)) {
        return '/admin/ujian/hasil';
    }

    return path;
};

/**
 * Hanya satu item menu yang aktif: item dengan path terpanjang yang cocok dengan URL sekarang
 * (mis. /admin/siswa/mutasi mengalahkan /admin/siswa). Item dengan path sama dibedakan lewat query.
 */
export function usePathActive(hrefs: string[]) {
    const page = usePage();
    const [rawPath, currentQuery = ''] = page.url.split('?');
    const currentPath = resolveNavPath(rawPath);

    const matches = hrefs.filter((href) => {
        const path = href.split('?')[0];

        return currentPath === path || currentPath.startsWith(`${path}/`);
    });
    const longest = Math.max(
        -1,
        ...matches.map((href) => href.split('?')[0].length),
    );
    const candidates = matches.filter(
        (href) => href.split('?')[0].length === longest,
    );
    const best =
        candidates.find(
            (href) =>
                (href.split('?')[1] ?? '') !== '' &&
                currentQuery.includes(href.split('?')[1]),
        ) ??
        candidates.find((href) => !href.includes('?')) ??
        candidates[0];

    return (href: string): boolean => best !== undefined && href === best;
}

/**
 * Warna aksen per grup menu (ADR-032): dipakai ikon judul halaman. Enam warna untuk 15 grup,
 * jadi grup yang berjauhan boleh berbagi warna; grup keuangan mengikuti makna yang sudah tetap.
 */
export const groupAccents: Record<string, Accent> = {
    ppdb: 'amber',
    pengguna: 'blue',
    akademik: 'amber',
    'e-learning': 'magenta',
    rapor: 'violet',
    absensi: 'teal',
    kesiswaan: 'orange',
    keagamaan: 'teal',
    keuangan: 'teal',
    akuntansi: 'blue',
    kantin: 'orange',
    fasilitas: 'amber',
    helpdesk: 'magenta',
    website: 'blue',
    laporan: 'violet',
    pengaturan: 'blue',
};

/** Grup menu staf yang memuat halaman aktif (pencocokan sama dengan sidebar), atau null. */
export function useActiveNavGroup(): StaffNavGroup | null {
    const navigation =
        usePage<{ navigation?: StaffNavGroup[] }>().props.navigation ?? [];
    const isActive = usePathActive(
        navigation.flatMap((group) => group.items.map((item) => item.href)),
    );

    return (
        navigation.find((group) =>
            group.items.some((item) => isActive(item.href)),
        ) ?? null
    );
}
