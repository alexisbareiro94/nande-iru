export type UserRole = 'admin' | 'cajero' | 'jefe_taller' | 'vendedor' | 'lectura';

export interface RolOption {
    value: UserRole;
    label: string;
    description: string;
}

export type User = {
    id: number;
    tenant_id?: number;
    name: string;
    username?: string | null;
    email: string;
    rol: UserRole | { value: UserRole; label?: string };
    activo: boolean;
    ultimo_acceso_at?: string | null;
    avatar?: string;
    email_verified_at?: string | null;
    created_at: string;
    updated_at: string;
    empleado?: any;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    tenant?: any;
};
