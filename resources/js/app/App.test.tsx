import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { directionFor } from '@/i18n';
import { me, mockApi, renderApp } from '@/test/render';

describe('sign in', () => {
    it('sends guests to the sign-in page', async () => {
        mockApi(() => ({ status: 200, body: { me: null } }));
        renderApp('/');
        expect(await screen.findByRole('heading', { name: 'Sign in to SchoolMS' })).toBeInTheDocument();
    });

    it('shows the server error under the right field', async () => {
        mockApi((path) =>
            path === '/auth/session'
                ? { status: 200, body: { me: null } }
                : {
                      status: 422,
                      body: { message: 'x', errors: { login: ['These credentials do not match our records.'] } },
                  },
        );
        renderApp('/login');
        await userEvent.type(await screen.findByLabelText('Email, phone or username'), 'amina');
        await userEvent.type(screen.getByLabelText('Password'), 'wrong');
        await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
        expect(await screen.findByRole('alert')).toHaveTextContent('These credentials do not match our records.');
        expect(screen.getByLabelText('Email, phone or username')).toHaveAttribute('aria-invalid', 'true');
    });

    it('sends the CSRF token and goes to the 2-step page when asked', async () => {
        const fetchMock = mockApi((path) =>
            path === '/auth/session'
                ? { status: 200, body: { me: null } }
                : { status: 200, body: { two_factor: true } },
        );
        renderApp('/login');
        await userEvent.type(await screen.findByLabelText('Email, phone or username'), 'owner1');
        await userEvent.type(screen.getByLabelText('Password'), 'secret-pass');
        await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
        expect(await screen.findByRole('heading', { name: '2-step sign-in' })).toBeInTheDocument();
        const loginCall = fetchMock.mock.calls.find(([url]) => url === '/api/v1/auth/login');
        expect((loginCall?.[1]?.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('test-token');
    });

    it('shows a friendly message for a Google error in the link', async () => {
        mockApi(() => ({ status: 200, body: { me: null } }));
        renderApp('/login?error=no_account');
        expect(await screen.findByRole('alert')).toHaveTextContent('No account found. Ask your school to invite you.');
    });
});

describe('signed in', () => {
    it('shows the menu items the person may use, and sends the school with each call', async () => {
        const fetchMock = mockApi((path) => {
            if (path === '/auth/session') return { status: 200, body: { me: me() } };
            if (path === '/school') return { status: 200, body: { setup_completed: false } };
            return { status: 404, body: {} };
        });
        renderApp('/');
        expect(await screen.findByRole('heading', { name: 'Welcome, Amina Yusuf' })).toBeInTheDocument();
        expect(await screen.findByText('Finish setting up your school')).toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'Roles' }).length).toBeGreaterThan(0);
        await waitFor(() => {
            const schoolCall = fetchMock.mock.calls.find(([url]) => url === '/api/v1/school');
            expect((schoolCall?.[1]?.headers as Record<string, string>)['X-School']).toBe('s1');
        });
    });

    it('hides pages the person may not use', async () => {
        mockApi((path) =>
            path === '/auth/session'
                ? {
                      status: 200,
                      body: { me: me({ access: { is_owner: false, roles: ['parent'], permissions: [], fields: {} } }) },
                  }
                : { status: 403, body: {} },
        );
        renderApp('/settings/roles');
        expect(await screen.findByRole('heading', { name: 'Page not found' })).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Roles' })).not.toBeInTheDocument();
    });

    it('asks people in several schools to choose one', async () => {
        mockApi(() => ({
            status: 200,
            body: {
                me: me({
                    current_school: null,
                    access: null,
                    schools: [
                        { id: 'a', name: 'School A', code: 'A' },
                        { id: 'b', name: 'School B', code: 'B' },
                    ],
                }),
            },
        }));
        renderApp('/');
        expect(await screen.findByRole('button', { name: 'School B' })).toBeInTheDocument();
    });
});

describe('languages', () => {
    it('knows right-to-left languages', () => {
        expect(directionFor('ar')).toBe('rtl');
        expect(directionFor('ar-SA')).toBe('rtl');
        expect(directionFor('en')).toBe('ltr');
        expect(directionFor('am')).toBe('ltr');
    });
});
