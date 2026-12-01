import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { post } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import type { Me } from '@/lib/types';
import { useSubmit } from '@/lib/useSubmit';
import { AuthLayout, FormError } from './AuthLayout';

function guessTimezone(): string {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone;
    } catch {
        return 'UTC';
    }
}

export function SignupPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { me, setMe } = useSession();
    const [form, setForm] = useState({
        school_name: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        country: '',
        currency: '',
        timezone: guessTimezone(),
        calendar: 'gregorian',
    });
    const set = (key: keyof typeof form) => (value: string) => setForm((f) => ({ ...f, [key]: value }));

    const submit = useSubmit(async () => {
        setMe(
            await post<Me>('/signup', {
                ...form,
                country: form.country.toUpperCase(),
                currency: form.currency.toUpperCase(),
            }),
        );
        navigate('/settings/school');
    });

    function onSubmit(event: FormEvent) {
        event.preventDefault();
        void submit.run();
    }

    return (
        <AuthLayout
            title={t('signup.title')}
            description={t('signup.subtitle')}
            footer={me ? null : <Link to="/login">{t('auth.signIn')}</Link>}
        >
            <form className="grid gap-4" onSubmit={onSubmit} noValidate>
                <FormError message={submit.error} />
                <Field
                    label={t('signup.schoolName')}
                    value={form.school_name}
                    onChange={(e) => set('school_name')(e.target.value)}
                    error={submit.field('school_name')}
                    required
                />
                {me ? null : (
                    <>
                        <Field
                            label={t('signup.yourName')}
                            autoComplete="name"
                            value={form.name}
                            onChange={(e) => set('name')(e.target.value)}
                            error={submit.field('name')}
                            required
                        />
                        <Field
                            label={t('signup.email')}
                            type="email"
                            autoComplete="email"
                            value={form.email}
                            onChange={(e) => set('email')(e.target.value)}
                            error={submit.field('email')}
                            required
                        />
                        <Field
                            label={t('auth.password')}
                            type="password"
                            autoComplete="new-password"
                            value={form.password}
                            onChange={(e) => set('password')(e.target.value)}
                            error={submit.field('password')}
                            required
                        />
                        <Field
                            label={t('auth.confirmPassword')}
                            type="password"
                            autoComplete="new-password"
                            value={form.password_confirmation}
                            onChange={(e) => set('password_confirmation')(e.target.value)}
                            required
                        />
                    </>
                )}
                <div className="grid grid-cols-2 gap-3">
                    <Field
                        label={t('signup.country')}
                        maxLength={2}
                        autoCapitalize="characters"
                        value={form.country}
                        onChange={(e) => set('country')(e.target.value)}
                        error={submit.field('country')}
                        required
                    />
                    <Field
                        label={t('signup.currency')}
                        maxLength={3}
                        autoCapitalize="characters"
                        value={form.currency}
                        onChange={(e) => set('currency')(e.target.value)}
                        error={submit.field('currency')}
                        required
                    />
                </div>
                <Field
                    label={t('signup.timezone')}
                    value={form.timezone}
                    onChange={(e) => set('timezone')(e.target.value)}
                    error={submit.field('timezone')}
                    required
                />
                <fieldset className="grid gap-2">
                    <Label asChild>
                        <legend>{t('signup.calendar')}</legend>
                    </Label>
                    <div className="flex gap-4 text-sm">
                        {(['gregorian', 'ethiopian'] as const).map((calendar) => (
                            <label key={calendar} className="flex items-center gap-2">
                                <input
                                    type="radio"
                                    name="calendar"
                                    className="accent-primary"
                                    checked={form.calendar === calendar}
                                    onChange={() => set('calendar')(calendar)}
                                />
                                {t(`signup.${calendar}`)}
                            </label>
                        ))}
                    </div>
                </fieldset>
                <Button type="submit" size="lg" disabled={submit.busy}>
                    {t('signup.create')}
                </Button>
            </form>
        </AuthLayout>
    );
}
