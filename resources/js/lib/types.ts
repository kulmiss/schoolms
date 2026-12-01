export interface Me {
    user: {
        id: string;
        name: string;
        email: string | null;
        phone: string | null;
        username: string | null;
        locale: string | null;
        two_factor_enabled: boolean;
        is_platform_staff: boolean;
    };
    schools: { id: string; name: string; code: string }[];
    current_school: string | null;
    access: {
        is_owner: boolean;
        roles: string[];
        permissions: string[];
        fields: Record<string, 'hidden' | 'view' | 'edit'>;
    } | null;
}

export interface LoginResult extends Partial<Me> {
    two_factor: boolean;
}
