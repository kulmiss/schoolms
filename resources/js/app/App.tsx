import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { lazy, Suspense, type ReactNode } from 'react';
import { I18nextProvider } from 'react-i18next';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router';
import i18n from '@/i18n';
import { SessionProvider } from '@/lib/session';
import { useSession } from '@/lib/session-core';
import { ThemeProvider } from '@/lib/theme';
import { NotFoundPage } from '@/pages/NotFoundPage';

// Each page loads only when opened, so the first screen is small and fast on phones.
const ForgotPasswordPage = lazy(() =>
    import('@/pages/auth/PasswordPages').then((module) => ({ default: module.ForgotPasswordPage })),
);
const ResetPasswordPage = lazy(() =>
    import('@/pages/auth/PasswordPages').then((module) => ({ default: module.ResetPasswordPage })),
);
const InvitePage = lazy(() => import('@/pages/auth/InvitePage').then((module) => ({ default: module.InvitePage })));
const LoginPage = lazy(() => import('@/pages/auth/LoginPage').then((module) => ({ default: module.LoginPage })));
const PinLoginPage = lazy(() =>
    import('@/pages/auth/PinLoginPage').then((module) => ({ default: module.PinLoginPage })),
);
const SignupPage = lazy(() => import('@/pages/auth/SignupPage').then((module) => ({ default: module.SignupPage })));
const TwoFactorPage = lazy(() =>
    import('@/pages/auth/TwoFactorPage').then((module) => ({ default: module.TwoFactorPage })),
);
const ChooseSchoolPage = lazy(() =>
    import('@/pages/ChooseSchoolPage').then((module) => ({ default: module.ChooseSchoolPage })),
);
const HomePage = lazy(() => import('@/pages/HomePage').then((module) => ({ default: module.HomePage })));
const BranchesPage = lazy(() =>
    import('@/pages/settings/BranchesPage').then((module) => ({ default: module.BranchesPage })),
);
const MembersPage = lazy(() =>
    import('@/pages/settings/MembersPage').then((module) => ({ default: module.MembersPage })),
);
const RolesPage = lazy(() => import('@/pages/settings/RolesPage').then((module) => ({ default: module.RolesPage })));
const SchoolSettingsPage = lazy(() =>
    import('@/pages/settings/SchoolSettingsPage').then((module) => ({ default: module.SchoolSettingsPage })),
);
const SecurityPage = lazy(() =>
    import('@/pages/settings/SecurityPage').then((module) => ({ default: module.SecurityPage })),
);
const AppShell = lazy(() => import('@/components/layout/AppShell').then((module) => ({ default: module.AppShell })));

function Splash() {
    return (
        <div className="grid min-h-dvh place-items-center text-muted-foreground" role="status">
            {i18n.t('app.loading')}
        </div>
    );
}

/** Signed in, with a school chosen. */
function RequireSchool({ children }: { children: ReactNode }) {
    const { me, loading } = useSession();
    const location = useLocation();

    if (loading) return <Splash />;
    if (!me) return <Navigate to="/login" replace state={{ from: location.pathname }} />;
    if (!me.current_school) return <Navigate to="/choose-school" replace />;
    return children;
}

function RequireUser({ children }: { children: ReactNode }) {
    const { me, loading } = useSession();
    if (loading) return <Splash />;
    return me ? children : <Navigate to="/login" replace />;
}

function GuestOnly({ children }: { children: ReactNode }) {
    const { me, loading } = useSession();
    if (loading) return <Splash />;
    return me ? <Navigate to="/" replace /> : children;
}

function RequirePermission({ permission, children }: { permission: string; children: ReactNode }) {
    const { can } = useSession();
    return can(permission) ? children : <NotFoundPage />;
}

export function AppRoutes() {
    return (
        <Suspense fallback={<Splash />}>
            <Routes>
                <Route
                    path="/login"
                    element={
                        <GuestOnly>
                            <LoginPage />
                        </GuestOnly>
                    }
                />
                <Route
                    path="/login/two-factor"
                    element={
                        <GuestOnly>
                            <TwoFactorPage />
                        </GuestOnly>
                    }
                />
                <Route
                    path="/pin"
                    element={
                        <GuestOnly>
                            <PinLoginPage />
                        </GuestOnly>
                    }
                />
                <Route
                    path="/forgot-password"
                    element={
                        <GuestOnly>
                            <ForgotPasswordPage />
                        </GuestOnly>
                    }
                />
                <Route path="/reset-password" element={<ResetPasswordPage />} />
                <Route path="/signup" element={<SignupPage />} />
                <Route path="/invite" element={<InvitePage />} />
                <Route path="/invite/:token" element={<InvitePage />} />
                <Route
                    path="/choose-school"
                    element={
                        <RequireUser>
                            <ChooseSchoolPage />
                        </RequireUser>
                    }
                />
                <Route
                    element={
                        <RequireSchool>
                            <AppShell />
                        </RequireSchool>
                    }
                >
                    <Route index element={<HomePage />} />
                    <Route
                        path="/members"
                        element={
                            <RequirePermission permission="members.view">
                                <MembersPage />
                            </RequirePermission>
                        }
                    />
                    <Route
                        path="/settings/school"
                        element={
                            <RequirePermission permission="school.settings.manage">
                                <SchoolSettingsPage />
                            </RequirePermission>
                        }
                    />
                    <Route
                        path="/settings/branches"
                        element={
                            <RequirePermission permission="branches.manage">
                                <BranchesPage />
                            </RequirePermission>
                        }
                    />
                    <Route
                        path="/settings/roles"
                        element={
                            <RequirePermission permission="roles.manage">
                                <RolesPage />
                            </RequirePermission>
                        }
                    />
                    <Route path="/account/security" element={<SecurityPage />} />
                    <Route path="*" element={<NotFoundPage />} />
                </Route>
            </Routes>
        </Suspense>
    );
}

export function Providers({ children, client }: { children: ReactNode; client?: QueryClient }) {
    return (
        <QueryClientProvider
            client={client ?? new QueryClient({ defaultOptions: { queries: { refetchOnWindowFocus: false } } })}
        >
            <I18nextProvider i18n={i18n}>
                <ThemeProvider>
                    <SessionProvider>{children}</SessionProvider>
                </ThemeProvider>
            </I18nextProvider>
        </QueryClientProvider>
    );
}

export function App() {
    return (
        <Providers>
            <BrowserRouter>
                <AppRoutes />
            </BrowserRouter>
        </Providers>
    );
}
