import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { get, patch, post } from '@/lib/api';
import { useSubmit } from '@/lib/useSubmit';
import { FormError } from '../auth/AuthLayout';
import { PageHeader } from '../PageHeader';

interface School {
    name: string;
    country: string;
    currency: string;
    timezone: string;
    calendar: string;
    date_format: string;
    week_start: number;
    weekend_days: number[];
    setup_completed: boolean;
    settings: Record<string, unknown>;
}

const LEVELS = ['kg', 'primary', 'secondary', 'tuition', 'language', 'computer', 'skills'];
const DATE_FORMATS = ['DD/MM/YYYY', 'MM/DD/YYYY', 'YYYY-MM-DD', 'DD.MM.YYYY'];
const IDLE = [0, 5, 10, 15, 30, 60, 120, 240, 480];
const selectClass = 'h-10 rounded-md border border-input bg-card px-3 text-sm';

export function SchoolSettingsPage() {
    const { t } = useTranslation();
    const query = useQuery({ queryKey: ['school'], queryFn: () => get<School>('/school') });

    if (!query.data) return <p>{t('app.loading')}</p>;

    return <SettingsForm school={query.data} />;
}

function SettingsForm({ school }: { school: School }) {
    const { t } = useTranslation();
    const client = useQueryClient();
    const [basics, setBasics] = useState<Partial<School>>(() => {
        const { settings: _settings, ...rest } = school;
        void _settings;
        return rest;
    });
    const [settings, setSettings] = useState<Record<string, unknown>>(school.settings);
    const [saved, setSaved] = useState(false);
    const days = t('settings.days', { returnObjects: true }) as string[];

    const save = useSubmit(async () => {
        await patch('/school', {
            name: basics.name,
            country: basics.country,
            currency: basics.currency,
            timezone: basics.timezone,
            calendar: basics.calendar,
            date_format: basics.date_format,
            week_start: basics.week_start,
            weekend_days: basics.weekend_days,
        });
        client.setQueryData(['school'], await patch<School>('/school/settings', { settings }));
        setSaved(true);
    });
    const complete = useSubmit(async () =>
        client.setQueryData(['school'], await post<School>('/school/setup/complete')),
    );

    const levels = (settings['school.levels'] as string[] | undefined) ?? [];
    const weekend = basics.weekend_days ?? [];

    return (
        <>
            <PageHeader title={t('settings.title')} />
            <form
                className="grid gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    setSaved(false);
                    void save.run();
                }}
            >
                <FormError message={save.error} />
                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings.basics')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label={t('settings.name')}
                            value={basics.name ?? ''}
                            onChange={(e) => setBasics({ ...basics, name: e.target.value })}
                            error={save.field('name')}
                        />
                        <Field
                            label={t('settings.country')}
                            maxLength={2}
                            value={basics.country ?? ''}
                            onChange={(e) => setBasics({ ...basics, country: e.target.value.toUpperCase() })}
                            error={save.field('country')}
                        />
                        <Field
                            label={t('settings.currency')}
                            maxLength={3}
                            value={basics.currency ?? ''}
                            onChange={(e) => setBasics({ ...basics, currency: e.target.value.toUpperCase() })}
                            error={save.field('currency')}
                        />
                        <Field
                            label={t('settings.timezone')}
                            value={basics.timezone ?? ''}
                            onChange={(e) => setBasics({ ...basics, timezone: e.target.value })}
                            error={save.field('timezone')}
                        />
                        <div className="grid gap-1.5">
                            <Label htmlFor="calendar">{t('signup.calendar')}</Label>
                            <select
                                id="calendar"
                                className={selectClass}
                                value={basics.calendar}
                                onChange={(e) => setBasics({ ...basics, calendar: e.target.value })}
                            >
                                <option value="gregorian">{t('signup.gregorian')}</option>
                                <option value="ethiopian">{t('signup.ethiopian')}</option>
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="date_format">{t('settings.dateFormat')}</Label>
                            <select
                                id="date_format"
                                className={selectClass}
                                value={basics.date_format}
                                onChange={(e) => setBasics({ ...basics, date_format: e.target.value })}
                            >
                                {DATE_FORMATS.map((f) => (
                                    <option key={f}>{f}</option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="week_start">{t('settings.weekStart')}</Label>
                            <select
                                id="week_start"
                                className={selectClass}
                                value={basics.week_start}
                                onChange={(e) => setBasics({ ...basics, week_start: Number(e.target.value) })}
                            >
                                {days.map((day, index) => (
                                    <option key={day} value={index}>
                                        {day}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <fieldset className="grid gap-1.5">
                            <legend className="text-sm font-medium">{t('settings.weekend')}</legend>
                            <div className="flex flex-wrap gap-3 text-sm">
                                {days.map((day, index) => (
                                    <label key={day} className="flex items-center gap-1.5">
                                        <input
                                            type="checkbox"
                                            className="accent-primary"
                                            checked={weekend.includes(index)}
                                            onChange={(e) =>
                                                setBasics({
                                                    ...basics,
                                                    weekend_days: e.target.checked
                                                        ? [...weekend, index]
                                                        : weekend.filter((d) => d !== index),
                                                })
                                            }
                                        />
                                        {day.slice(0, 3)}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings.levels')}</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-4 text-sm">
                        {LEVELS.map((level) => (
                            <label key={level} className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="accent-primary"
                                    checked={levels.includes(level)}
                                    onChange={(e) =>
                                        setSettings({
                                            ...settings,
                                            'school.levels': e.target.checked
                                                ? [...levels, level]
                                                : levels.filter((l) => l !== level),
                                        })
                                    }
                                />
                                {t(`levels.${level}`)}
                            </label>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('settings.security')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="accent-primary"
                                checked={settings['security.require_two_factor_staff'] === true}
                                onChange={(e) =>
                                    setSettings({ ...settings, 'security.require_two_factor_staff': e.target.checked })
                                }
                            />
                            {t('settings.requireTwoFactor')}
                        </label>
                        <div className="grid max-w-xs gap-1.5">
                            <Label htmlFor="idle">{t('settings.idle')}</Label>
                            <select
                                id="idle"
                                className={selectClass}
                                value={Number(settings['security.staff_idle_minutes'] ?? 0)}
                                onChange={(e) =>
                                    setSettings({ ...settings, 'security.staff_idle_minutes': Number(e.target.value) })
                                }
                            >
                                {IDLE.map((m) => (
                                    <option key={m} value={m}>
                                        {m === 0 ? t('settings.off') : t('settings.minutes', { count: m })}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid max-w-xs gap-1.5">
                            <Label htmlFor="id_mode">{t('settings.idMode')}</Label>
                            <select
                                id="id_mode"
                                className={selectClass}
                                value={String(settings['students.id_mode'] ?? 'auto')}
                                onChange={(e) => setSettings({ ...settings, 'students.id_mode': e.target.value })}
                            >
                                <option value="auto">{t('settings.idAuto')}</option>
                                <option value="manual">{t('settings.idManual')}</option>
                            </select>
                        </div>
                        <Field
                            label={t('settings.studentId')}
                            value={String(settings['students.id_format'] ?? '')}
                            onChange={(e) => setSettings({ ...settings, 'students.id_format': e.target.value })}
                            hint={t('settings.idHint')}
                            error={save.field('students.id_format') ?? save.field('students')}
                        />
                    </CardContent>
                </Card>

                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" disabled={save.busy}>
                        {t('app.save')}
                    </Button>
                    {saved ? (
                        <span role="status" className="text-sm text-success">
                            {t('app.saved')}
                        </span>
                    ) : null}
                    {!school.setup_completed ? (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => void complete.run()}
                            disabled={complete.busy}
                        >
                            {t('settings.complete')}
                        </Button>
                    ) : null}
                    <FormError message={complete.error} />
                </div>
            </form>
        </>
    );
}
