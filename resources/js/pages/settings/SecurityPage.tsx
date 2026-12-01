import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { del, get, post } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import { useSubmit } from '@/lib/useSubmit';
import { FormError } from '../auth/AuthLayout';
import { PageHeader } from '../PageHeader';

interface LoginEvent {
    method: string;
    result: string;
    ip_address: string | null;
    user_agent: string | null;
    at: string;
}

export function SecurityPage() {
    const { t, i18n } = useTranslation();
    const { me, refresh } = useSession();
    const client = useQueryClient();
    const [setup, setSetup] = useState<{ secret: string; qr_svg: string } | null>(null);
    const [codes, setCodes] = useState<string[] | null>(null);
    const [code, setCode] = useState('');
    const [password, setPassword] = useState('');
    const history = useQuery({
        queryKey: ['login-history'],
        queryFn: () => get<{ data: LoginEvent[] }>('/auth/login-history'),
    });
    const enabled = me?.user.two_factor_enabled ?? false;

    const start = useSubmit(async () => setSetup(await post<{ secret: string; qr_svg: string }>('/auth/two-factor')));
    const confirm = useSubmit(async () => {
        setCodes((await post<{ recovery_codes: string[] }>('/auth/two-factor/confirm', { code })).recovery_codes);
        setSetup(null);
        await refresh();
    });
    const disable = useSubmit(async () => {
        await del('/auth/two-factor', { password });
        setPassword('');
        await refresh();
    });
    const everywhere = useSubmit(async () => {
        await post('/auth/logout-everywhere');
        await client.invalidateQueries({ queryKey: ['login-history'] });
    });

    return (
        <>
            <PageHeader title={t('security.title')} />
            <div className="grid gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            {t('security.twoFactor')}:{' '}
                            {enabled ? t('security.twoFactorOn') : t('security.twoFactorOff')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {codes ? (
                            <div className="grid gap-2" role="status">
                                <p className="font-medium">{t('security.recoveryTitle')}</p>
                                <p className="text-sm text-muted-foreground">{t('security.recoveryHelp')}</p>
                                <ul className="grid grid-cols-2 gap-1 font-mono text-sm">
                                    {codes.map((c) => (
                                        <li key={c}>{c}</li>
                                    ))}
                                </ul>
                            </div>
                        ) : null}
                        {!enabled && !setup ? (
                            <div>
                                <FormError message={start.error} />
                                <Button onClick={() => void start.run()} disabled={start.busy}>
                                    {t('security.turnOn')}
                                </Button>
                            </div>
                        ) : null}
                        {setup ? (
                            <form
                                className="grid gap-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void confirm.run();
                                }}
                            >
                                <p className="text-sm">{t('security.scan')}</p>
                                <img
                                    className="size-48 rounded bg-white p-2"
                                    alt={t('security.scan')}
                                    src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(setup.qr_svg)}`}
                                />
                                <code className="break-all text-xs">{setup.secret}</code>
                                <Field
                                    label={t('auth.code')}
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    value={code}
                                    onChange={(e) => setCode(e.target.value)}
                                    error={confirm.field('code')}
                                />
                                <Button type="submit" disabled={confirm.busy}>
                                    {t('auth.verify')}
                                </Button>
                            </form>
                        ) : null}
                        {enabled ? (
                            <form
                                className="grid max-w-sm gap-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    void disable.run();
                                }}
                            >
                                <Field
                                    label={t('auth.password')}
                                    type="password"
                                    autoComplete="current-password"
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    error={disable.field('password')}
                                />
                                <Button type="submit" variant="destructive" disabled={disable.busy}>
                                    {t('security.turnOff')}
                                </Button>
                            </form>
                        ) : null}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('auth.signOutEverywhere')}</CardTitle>
                        <CardDescription>{t('security.signOutAllHelp')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Button variant="outline" onClick={() => void everywhere.run()} disabled={everywhere.busy}>
                            {t('auth.signOutEverywhere')}
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('security.history')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul className="divide-y text-sm">
                            {history.data?.data.map((event, index) => (
                                <li key={`${event.at}-${index}`} className="flex flex-wrap justify-between gap-2 py-2">
                                    <span>
                                        {t(`security.methods.${event.method}`, { defaultValue: event.method })} ·{' '}
                                        {t(`security.results.${event.result}`, { defaultValue: event.result })}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {new Date(event.at).toLocaleString(i18n.language)} · {event.ip_address}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
