import type { Dictionary } from '@/lib/i18n';

/** Shared props of every back-office page (App\Modules\BackOffice\Http\Middleware\HandleInertiaRequests). */
export type Locale = 'en' | 'si' | 'ta';

export type StaffProp = {
    id: number;
    name: string;
    email: string;
    roles: string[];
    permissions: string[];
};

export type NavGroup = { key: string; items: { key: string; href: string }[] };

export type Status = { tone: 'success' | 'error'; message: string };

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            app: { name: string; locale: Locale; locales: { code: Locale; name: string }[] };
            shell_urls: { home: string; sign_out: string; locale: string; website: string };
            t: { ui: Dictionary; audit: Dictionary; catalogue: Dictionary; fields: Dictionary; features: Dictionary; settings: Dictionary };
            staff: StaffProp | null;
            nav: NavGroup[];
            flash: { status: Status | null };
        };
    }
}
