export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
}

export interface Spot {
    id: number;
    user_id?: number | null;
    name: string;
    latitude: number | string;
    longitude: number | string;
    bortle_scale: number;
    elevation?: number | null;
    description?: string | null;
    is_verified: boolean;
    created_at?: string;
    updated_at?: string;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
    };
};