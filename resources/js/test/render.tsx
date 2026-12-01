import { QueryClient } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { vi } from 'vitest';
import { AppRoutes, Providers } from '@/app/App';

type Handler = (path: string, init: RequestInit) => { status: number; body?: unknown };

/** Fake server: each call goes to the handler with the API path (without /api/v1). */
export function mockApi(handler: Handler) {
    const fetchMock = vi.fn(async (input: string, init: RequestInit = {}) => {
        if (input === '/sanctum/csrf-cookie') {
            document.cookie = 'XSRF-TOKEN=test-token';
            return new Response(null, { status: 204 });
        }
        const { status, body } = handler(input.replace('/api/v1', ''), init);
        return new Response(body === undefined ? null : JSON.stringify(body), {
            status,
            headers: { 'Content-Type': 'application/json' },
        });
    });
    vi.stubGlobal('fetch', fetchMock);
    return fetchMock;
}

export function renderApp(path: string) {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    return render(
        <Providers client={client}>
            <MemoryRouter initialEntries={[path]}>
                <AppRoutes />
            </MemoryRouter>
        </Providers>,
    );
}

export const me = (overrides: Record<string, unknown> = {}) => ({
    user: {
        id: 'u1',
        name: 'Amina Yusuf',
        email: 'amina@example.com',
        phone: null,
        username: 'amina',
        locale: 'en',
        two_factor_enabled: false,
        is_platform_staff: false,
    },
    schools: [{ id: 's1', name: 'Hillside School', code: 'HS' }],
    current_school: 's1',
    access: {
        is_owner: true,
        roles: ['owner'],
        permissions: ['members.view', 'roles.manage', 'branches.manage', 'school.settings.manage'],
        fields: {},
    },
    ...overrides,
});
