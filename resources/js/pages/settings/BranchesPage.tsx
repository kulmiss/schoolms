import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { del, get, post } from '@/lib/api';
import { useSubmit } from '@/lib/useSubmit';
import { FormError } from '../auth/AuthLayout';
import { PageHeader } from '../PageHeader';

interface Branch {
    id: string;
    name: string;
    code: string;
    is_main: boolean;
}

export function BranchesPage() {
    const { t } = useTranslation();
    const client = useQueryClient();
    const branches = useQuery({ queryKey: ['branches'], queryFn: () => get<{ data: Branch[] }>('/branches') });
    const [form, setForm] = useState({ name: '', code: '' });
    const refresh = () => client.invalidateQueries({ queryKey: ['branches'] });

    const add = useSubmit(async () => {
        await post('/branches', form);
        setForm({ name: '', code: '' });
        await refresh();
    });
    const [archiving, setArchiving] = useState<string | null>(null);
    const archive = useSubmit(async () => {
        if (archiving) await del(`/branches/${archiving}`);
        await refresh();
    });

    return (
        <>
            <PageHeader title={t('branches.title')} />
            <Card className="mb-6">
                <CardContent className="pt-6">
                    <form
                        className="grid items-end gap-3 sm:grid-cols-[1fr_10rem_auto]"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void add.run();
                        }}
                    >
                        <Field
                            label={t('branches.name')}
                            value={form.name}
                            onChange={(e) => setForm({ ...form, name: e.target.value })}
                            error={add.field('name')}
                        />
                        <Field
                            label={t('branches.code')}
                            value={form.code}
                            onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })}
                            error={add.field('code')}
                        />
                        <Button type="submit" disabled={add.busy}>
                            {t('branches.add')}
                        </Button>
                    </form>
                    <div className="mt-3">
                        <FormError message={add.error ?? archive.error} />
                    </div>
                </CardContent>
            </Card>
            <ul className="grid gap-2">
                {branches.data?.data.map((branch) => (
                    <li
                        key={branch.id}
                        className="flex items-center justify-between rounded-lg border bg-card px-4 py-3"
                    >
                        <span>
                            <span className="font-medium">{branch.name}</span>{' '}
                            <span className="text-sm text-muted-foreground">· {branch.code}</span>
                            {branch.is_main ? (
                                <span className="ms-2 rounded bg-primary/10 px-2 py-0.5 text-xs text-primary">
                                    {t('branches.main')}
                                </span>
                            ) : null}
                        </span>
                        {!branch.is_main ? (
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={archive.busy}
                                onClick={() => {
                                    setArchiving(branch.id);
                                    queueMicrotask(() => void archive.run());
                                }}
                            >
                                {t('branches.archive')}
                            </Button>
                        ) : null}
                    </li>
                ))}
            </ul>
        </>
    );
}
