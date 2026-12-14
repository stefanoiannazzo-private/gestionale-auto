export type AuthUser = {
    name: string;
    email: string;
    kind: 'platform' | 'tenant';
    role?: string;
    role_label?: string;
    can?: string[];
};

export type SharedProps = {
    area: 'central' | 'tenant' | null;
    appName: string;
    tenant: { name: string } | null;
    gestionalePath: string;
    auth: AuthUser | null;
    support?: { admin_name: string } | null;
    flash: { status?: string | null; error?: string | null; invitation_url?: string | null; access_link?: string | null };
    errors: Record<string, string>;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
