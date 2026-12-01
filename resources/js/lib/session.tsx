import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, type ReactNode } from 'react';
import { ApiError, get, onApiError, post, setSchool } from './api';
import { SessionContext, type SessionValue } from './session-core';
import type { Me } from './types';

export function SessionProvider({ children }: { children: ReactNode }) {
    const client = useQueryClient();
    const query = useQuery<Me | null>({
        queryKey: ['me'],
        queryFn: async () => {
            try {
                const { me: result } = await get<{ me: Me | null }>('/auth/session');
                // Set before any page asks for school data (child effects run before this provider's).
                setSchool(result?.current_school ?? null);
                return result;
            } catch (error) {
                if (error instanceof ApiError && error.status === 401) return null;
                throw error;
            }
        },
        staleTime: 60_000,
        retry: false,
    });

    const me = query.data ?? null;

    useEffect(() => {
        setSchool(me?.current_school ?? null);
    }, [me?.current_school]);

    const setMe = useCallback(
        (value: Me | null) => {
            setSchool(value?.current_school ?? null);
            client.setQueryData(['me'], value);
        },
        [client],
    );

    useEffect(
        () =>
            onApiError((error) => {
                if (error.status === 401) setMe(null);
            }),
        [setMe],
    );

    const value: SessionValue = {
        me,
        loading: query.isLoading,
        refresh: async () => {
            await client.invalidateQueries({ queryKey: ['me'] });
        },
        setMe,
        chooseSchool: async (id) => {
            setMe(await post<Me>('/auth/school', { school: id }));
            client.removeQueries({ predicate: (q) => q.queryKey[0] !== 'me' });
        },
        can: (permission) => me?.access?.is_owner === true || (me?.access?.permissions.includes(permission) ?? false),
        signOut: async () => {
            await post('/auth/logout');
            client.clear();
            setMe(null);
        },
    };

    return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}
