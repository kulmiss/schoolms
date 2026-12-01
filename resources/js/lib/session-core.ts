import { createContext, useContext } from 'react';
import type { Me } from './types';

export interface SessionValue {
    me: Me | null;
    loading: boolean;
    refresh: () => Promise<void>;
    setMe: (me: Me | null) => void;
    chooseSchool: (id: string) => Promise<void>;
    can: (permission: string) => boolean;
    signOut: () => Promise<void>;
}

export const SessionContext = createContext<SessionValue | null>(null);

export function useSession(): SessionValue {
    const value = useContext(SessionContext);
    if (!value) throw new Error('useSession must be inside SessionProvider');
    return value;
}
