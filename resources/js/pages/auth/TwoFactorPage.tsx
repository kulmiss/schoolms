import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { post } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import type { Me } from '@/lib/types';
import { useSubmit } from '@/lib/useSubmit';
import { AuthLayout, FormError } from './AuthLayout';

export function TwoFactorPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { setMe } = useSession();
    const [recovery, setRecovery] = useState(false);
    const [value, setValue] = useState('');

    const submit = useSubmit(async () => {
        setMe(await post<Me>('/auth/two-factor-challenge', recovery ? { recovery_code: value } : { code: value }));
        navigate('/');
    });

    function onSubmit(event: FormEvent) {
        event.preventDefault();
        void submit.run();
    }

    return (
        <AuthLayout title={t('auth.twoFactorTitle')} description={recovery ? undefined : t('auth.twoFactorHelp')}>
            <form className="grid gap-4" onSubmit={onSubmit}>
                <FormError message={submit.error} />
                <Field
                    label={recovery ? t('auth.recoveryCode') : t('auth.code')}
                    inputMode={recovery ? 'text' : 'numeric'}
                    autoComplete="one-time-code"
                    autoFocus
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                    error={submit.field('code') ?? submit.field('recovery_code')}
                />
                <Button type="submit" size="lg" disabled={submit.busy}>
                    {t('auth.verify')}
                </Button>
                <Button type="button" variant="link" onClick={() => setRecovery(!recovery)}>
                    {recovery ? t('auth.code') : t('auth.useRecovery')}
                </Button>
            </form>
        </AuthLayout>
    );
}
