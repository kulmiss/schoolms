import { useQuery } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useParams } from 'react-router';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { get, post } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import type { Me } from '@/lib/types';
import { useSubmit } from '@/lib/useSubmit';
import { AuthLayout, FormError } from './AuthLayout';

interface InvitationInfo {
    school: string;
    name: string;
    email: string | null;
    existing_account: boolean;
}

export function InvitePage() {
    const { t } = useTranslation();
    const params = useParams();
    const [code, setCode] = useState(params.token ?? '');
    const [entered, setEntered] = useState(params.token ?? '');

    if (!entered) {
        return (
            <AuthLayout title={t('invite.title')}>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        setEntered(code.trim());
                    }}
                >
                    <Field
                        label={t('invite.code')}
                        autoCapitalize="characters"
                        value={code}
                        onChange={(e) => setCode(e.target.value)}
                        required
                    />
                    <Button type="submit" size="lg">
                        {t('auth.verify')}
                    </Button>
                </form>
            </AuthLayout>
        );
    }

    return <AcceptInvitation tokenOrCode={entered} />;
}

function AcceptInvitation({ tokenOrCode }: { tokenOrCode: string }) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { me, setMe } = useSession();
    const info = useQuery({
        queryKey: ['invitation', tokenOrCode],
        queryFn: () => get<InvitationInfo>(`/invitations/${encodeURIComponent(tokenOrCode)}`),
        retry: false,
    });
    const [form, setForm] = useState({ name: '', username: '', password: '', password_confirmation: '' });

    const submit = useSubmit(async () => {
        setMe(
            await post<Me>('/invitations/accept', {
                invitation: tokenOrCode,
                ...form,
                name: form.name || info.data?.name,
            }),
        );
        navigate('/');
    });

    if (info.isLoading) return <AuthLayout title={t('app.loading')}>{null}</AuthLayout>;
    if (info.isError || !info.data)
        return <AuthLayout title={t('invite.invalid')}>{<Link to="/login">{t('auth.signIn')}</Link>}</AuthLayout>;

    const needsSignIn = !me && info.data.existing_account;

    return (
        <AuthLayout title={t('invite.joinTitle', { school: info.data.school })} description={info.data.name}>
            {needsSignIn ? (
                <div className="grid gap-4">
                    <p>{t('invite.signInFirst')}</p>
                    <Button asChild size="lg">
                        <Link to="/login">{t('auth.signIn')}</Link>
                    </Button>
                </div>
            ) : (
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        void submit.run();
                    }}
                >
                    <FormError message={submit.error} />
                    {me ? null : (
                        <>
                            <Field
                                label={t('signup.yourName')}
                                defaultValue={info.data.name}
                                onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
                                error={submit.field('name')}
                            />
                            <Field
                                label={t('auth.username')}
                                autoCapitalize="none"
                                value={form.username}
                                onChange={(e) => setForm((f) => ({ ...f, username: e.target.value }))}
                                error={submit.field('username')}
                            />
                            <Field
                                label={t('auth.password')}
                                type="password"
                                autoComplete="new-password"
                                value={form.password}
                                onChange={(e) => setForm((f) => ({ ...f, password: e.target.value }))}
                                error={submit.field('password')}
                            />
                            <Field
                                label={t('auth.confirmPassword')}
                                type="password"
                                autoComplete="new-password"
                                value={form.password_confirmation}
                                onChange={(e) => setForm((f) => ({ ...f, password_confirmation: e.target.value }))}
                            />
                        </>
                    )}
                    <Button type="submit" size="lg" disabled={submit.busy}>
                        {t('invite.accept')}
                    </Button>
                </form>
            )}
        </AuthLayout>
    );
}
