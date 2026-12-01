import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { post } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import type { LoginResult, Me } from '@/lib/types';
import { useSubmit } from '@/lib/useSubmit';
import { AuthLayout, FormError } from './AuthLayout';

const KNOWN_ERRORS = ['google_off', 'google_failed', 'google_unverified', 'no_account', 'verify_failed'];

export function LoginPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [params] = useSearchParams();
    const { setMe } = useSession();
    const [login, setLogin] = useState('');
    const [password, setPassword] = useState('');
    const [remember, setRemember] = useState(true);
    const urlError = params.get('error');

    const submit = useSubmit(async () => {
        const result = await post<LoginResult>('/auth/login', { login, password, remember });
        if (result.two_factor) {
            navigate('/login/two-factor');
            return;
        }
        setMe(result as Me);
        navigate('/');
    });

    function onSubmit(event: FormEvent) {
        event.preventDefault();
        void submit.run();
    }

    return (
        <AuthLayout
            title={t('auth.signInTitle')}
            footer={
                <>
                    {t('auth.noAccount')}{' '}
                    <Link className="font-medium text-primary" to="/signup">
                        {t('auth.startFree')}
                    </Link>
                </>
            }
        >
            <form className="grid gap-4" onSubmit={onSubmit} noValidate>
                <FormError
                    message={urlError && KNOWN_ERRORS.includes(urlError) ? t(`auth.errors.${urlError}`) : submit.error}
                />
                <Field
                    label={t('auth.login')}
                    name="login"
                    autoComplete="username"
                    autoCapitalize="none"
                    required
                    value={login}
                    onChange={(e) => setLogin(e.target.value)}
                    error={submit.field('login')}
                    hint={t('auth.loginHint')}
                />
                <Field
                    label={t('auth.password')}
                    name="password"
                    type="password"
                    autoComplete="current-password"
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    error={submit.field('password')}
                />
                <div className="flex items-center justify-between text-sm">
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4 accent-primary"
                            checked={remember}
                            onChange={(e) => setRemember(e.target.checked)}
                        />
                        {t('auth.remember')}
                    </label>
                    <Link className="text-primary" to="/forgot-password">
                        {t('auth.forgot')}
                    </Link>
                </div>
                <Button type="submit" size="lg" disabled={submit.busy}>
                    {t('auth.signIn')}
                </Button>
                <Button asChild variant="outline" size="lg">
                    <a href="/auth/google/redirect">{t('auth.google')}</a>
                </Button>
                <Link className="text-center text-sm text-primary" to="/pin">
                    {t('auth.pinLink')}
                </Link>
            </form>
        </AuthLayout>
    );
}
