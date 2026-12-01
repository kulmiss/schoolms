import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { post } from '@/lib/api';
import { useSubmit } from '@/lib/useSubmit';
import { AuthLayout, FormError } from './AuthLayout';

export function ForgotPasswordPage() {
    const { t } = useTranslation();
    const [email, setEmail] = useState('');
    const [message, setMessage] = useState<string | null>(null);
    const submit = useSubmit(async () =>
        setMessage((await post<{ message: string }>('/auth/forgot-password', { email })).message),
    );

    return (
        <AuthLayout
            title={t('auth.forgotTitle')}
            description={t('auth.forgotHelp')}
            footer={<Link to="/login">{t('auth.signIn')}</Link>}
        >
            <form
                className="grid gap-4"
                onSubmit={(e: FormEvent) => {
                    e.preventDefault();
                    void submit.run();
                }}
            >
                <FormError message={submit.error} />
                {message ? (
                    <p role="status" className="rounded-md bg-success/10 px-3 py-2 text-sm">
                        {message}
                    </p>
                ) : null}
                <Field
                    label={t('signup.email')}
                    type="email"
                    autoComplete="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    error={submit.field('email')}
                />
                <Button type="submit" size="lg" disabled={submit.busy}>
                    {t('auth.sendLink')}
                </Button>
            </form>
        </AuthLayout>
    );
}

export function ResetPasswordPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [params] = useSearchParams();
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const submit = useSubmit(async () => {
        await post('/auth/reset-password', {
            token: params.get('token') ?? '',
            email: params.get('email') ?? '',
            password,
            password_confirmation: confirmation,
        });
        navigate('/login');
    });

    return (
        <AuthLayout title={t('auth.resetTitle')}>
            <form
                className="grid gap-4"
                onSubmit={(e: FormEvent) => {
                    e.preventDefault();
                    void submit.run();
                }}
            >
                <FormError message={submit.error ?? submit.field('email') ?? null} />
                <Field
                    label={t('auth.newPassword')}
                    type="password"
                    autoComplete="new-password"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    error={submit.field('password')}
                />
                <Field
                    label={t('auth.confirmPassword')}
                    type="password"
                    autoComplete="new-password"
                    value={confirmation}
                    onChange={(e) => setConfirmation(e.target.value)}
                />
                <Button type="submit" size="lg" disabled={submit.busy}>
                    {t('app.save')}
                </Button>
            </form>
        </AuthLayout>
    );
}
