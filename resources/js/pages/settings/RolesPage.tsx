import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { get, post } from '@/lib/api';
import { useSubmit } from '@/lib/useSubmit';
import { FormError } from '../auth/AuthLayout';
import { PageHeader } from '../PageHeader';

interface Role {
    id: string;
    key: string | null;
    name: string;
    is_system: boolean;
    permissions: string[];
    members: number;
}

export function RolesPage() {
    const { t } = useTranslation();
    const client = useQueryClient();
    const roles = useQuery({ queryKey: ['roles'], queryFn: () => get<{ data: Role[] }>('/roles') });
    const catalog = useQuery({
        queryKey: ['catalog'],
        queryFn: () => get<{ permissions: Record<string, string> }>('/access/catalog'),
    });
    const [name, setName] = useState('');
    const [chosen, setChosen] = useState<string[]>([]);

    const create = useSubmit(async () => {
        await post('/roles', { name, permissions: chosen, field_access: {} });
        setName('');
        setChosen([]);
        await client.invalidateQueries({ queryKey: ['roles'] });
    });

    return (
        <>
            <PageHeader title={t('roles.title')} />
            <ul className="mb-8 grid gap-2">
                {roles.data?.data.map((role) => (
                    <li key={role.id} className="flex items-center justify-between rounded-lg border bg-card px-4 py-3">
                        <span className="font-medium">
                            {role.name}
                            {role.is_system ? (
                                <span className="ms-2 text-xs text-muted-foreground">{t('roles.system')}</span>
                            ) : null}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {t('roles.members', { count: role.members })}
                        </span>
                    </li>
                ))}
            </ul>
            <Card>
                <CardHeader>
                    <CardTitle>{t('roles.new')}</CardTitle>
                </CardHeader>
                <CardContent>
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void create.run();
                        }}
                    >
                        <FormError message={create.error} />
                        <Field
                            label={t('roles.name')}
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            error={create.field('name')}
                        />
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">{t('roles.permissions')}</legend>
                            {Object.keys(catalog.data?.permissions ?? {}).map((key) => (
                                <label key={key} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="accent-primary"
                                        checked={chosen.includes(key)}
                                        onChange={(e) =>
                                            setChosen(
                                                e.target.checked ? [...chosen, key] : chosen.filter((c) => c !== key),
                                            )
                                        }
                                    />
                                    <code className="text-xs">{key}</code>
                                </label>
                            ))}
                        </fieldset>
                        <Button type="submit" disabled={create.busy} className="justify-self-start">
                            {t('roles.create')}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </>
    );
}
