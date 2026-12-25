export type User = {
    id: number;
    name: string;
    first_name: string;
    last_name: string;
    email: string;
    phone: string | null;
    avatar?: string;
    email_verified_at: string | null;
};

export type Auth = {
    user: User | null;
    area: 'admin' | 'therapist' | 'client' | null;
    permissions: string[];
    unread: number;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
