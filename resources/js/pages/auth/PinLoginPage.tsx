import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { post } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import type { LoginResult, Me } from '@/lib/types';
import { useSubmit } from '@/lib/useSubmit';
import { AuthLayout, FormError } from './AuthLayout';

export function PinLoginPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { setMe } = useSession();
    const [username, setUsername] = useState('');
    const [pin, setPin] = useState('');

    const submit = useSubmit(async () => {
        const result = await post<LoginResult>('/auth/pin-login', { username, pin });
        setMe(result as Me);
        navigate('/');
    });

    function onSubmit(event: FormEvent) {
        event.preventDefault();
        void submit.run();
    }

    return (
        <AuthLayout title={t('auth.pinTitle')} footer={<Link to="/login">{t('auth.signIn')}</Link>}>
            <form className="grid gap-4" onSubmit={onSubmit}>
                <FormError message={submit.error} />
                <Field
                    label={t('auth.username')}
                    autoCapitalize="none"
                    autoComplete="username"
                    value={username}
                    onChange={(e) => setUsername(e.target.value)}
                    error={submit.field('username')}
                />
                <Field
                    label={t('auth.pin')}
                    type="password"
                    inputMode="numeric"
                    autoComplete="current-password"
                    maxLength={6}
                    value={pin}
                    onChange={(e) => setPin(e.target.value.replace(/\D/g, ''))}
                    error={submit.field('pin')}
                />
                <Button type="submit" size="lg" disabled={submit.busy}>
                    {t('auth.signIn')}
                </Button>
            </form>
        </AuthLayout>
    );
}
