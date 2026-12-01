import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { patch, post, get } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import { useSubmit } from '@/lib/useSubmit';
import { FormError } from '../auth/AuthLayout';
import { PageHeader } from '../PageHeader';

interface Member {
    id: string;
    name: string;
    username: string | null;
    email: string | null;
    phone: string | null;
    status: string;
    is_owner: boolean;
    roles: { role: string; name: string; branch: string | null }[];
}

const INVITE_ROLES = ['principal', 'vice_principal', 'registrar', 'accountant', 'teacher', 'parent', 'student'];

export function MembersPage() {
    const { t } = useTranslation();
    const { can } = useSession();
    const client = useQueryClient();
    const [search, setSearch] = useState('');
    const members = useQuery({
        queryKey: ['members', search],
        queryFn: () => get<{ data: Member[] }>(`/members?search=${encodeURIComponent(search)}`),
    });
    const canManage = can('members.manage');

    return (
        <>
            <PageHeader title={t('members.title')} actions={can('members.invite') ? <InviteDialog /> : null} />
            <div className="mb-4 max-w-sm">
                <Field label={t('nav.search')} value={search} onChange={(e) => setSearch(e.target.value)} />
            </div>
            <div className="overflow-x-auto rounded-lg border bg-card">
                <table className="w-full text-sm">
                    <thead className="bg-muted text-start text-xs uppercase text-muted-foreground">
                        <tr>
                            <th className="px-4 py-2 text-start">{t('members.name')}</th>
                            <th className="px-4 py-2 text-start">{t('members.roles')}</th>
                            <th className="px-4 py-2 text-start">{t('members.status')}</th>
                            <th className="px-4 py-2" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {members.data?.data.map((m) => (
                            <tr key={m.id}>
                                <td className="px-4 py-3">
                                    <div className="font-medium">{m.name}</div>
                                    <div className="text-xs text-muted-foreground">
                                        {[m.username, m.email, m.phone].filter(Boolean).join(' · ')}
                                    </div>
                                </td>
                                <td className="px-4 py-3">
                                    {m.is_owner ? t('members.owner') : m.roles.map((r) => r.name).join(', ')}
                                </td>
                                <td className="px-4 py-3">{t(`members.${m.status}`, { defaultValue: m.status })}</td>
                                <td className="px-4 py-3 text-end">
                                    {canManage && !m.is_owner ? (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                void patch(`/members/${m.id}/status`, {
                                                    status: m.status === 'active' ? 'suspended' : 'active',
                                                }).then(() => client.invalidateQueries({ queryKey: ['members'] }))
                                            }
                                        >
                                            {m.status === 'active' ? t('members.suspend') : t('members.activate')}
                                        </Button>
                                    ) : null}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {members.data?.data.length === 0 ? (
                    <p className="p-6 text-center text-muted-foreground">{t('members.empty')}</p>
                ) : null}
            </div>
        </>
    );
}

function InviteDialog() {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({ name: '', email: '', phone: '', role: 'teacher' });
    const [result, setResult] = useState<string | null>(null);
    const submit = useSubmit(async () => {
        const response = await post<{ code: string }>('/invitations', {
            ...form,
            email: form.email || null,
            phone: form.phone || null,
        });
        setResult(response.code);
    });

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                if (!value) setResult(null);
            }}
        >
            <DialogTrigger asChild>
                <Button>{t('members.invite')}</Button>
            </DialogTrigger>
            <DialogContent aria-describedby={undefined} className="p-6">
                <DialogTitle className="mb-4 text-lg font-semibold">{t('members.inviteTitle')}</DialogTitle>
                {result ? (
                    <p role="status" className="rounded-md bg-success/10 p-3">
                        {t('members.inviteSent', { code: result })}
                    </p>
                ) : (
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void submit.run();
                        }}
                    >
                        <FormError message={submit.error} />
                        <Field
                            label={t('members.name')}
                            value={form.name}
                            onChange={(e) => setForm({ ...form, name: e.target.value })}
                            error={submit.field('name')}
                        />
                        <Field
                            label={t('members.email')}
                            type="email"
                            value={form.email}
                            onChange={(e) => setForm({ ...form, email: e.target.value })}
                            error={submit.field('email')}
                        />
                        <Field
                            label={t('members.phone')}
                            type="tel"
                            value={form.phone}
                            onChange={(e) => setForm({ ...form, phone: e.target.value })}
                            error={submit.field('phone')}
                        />
                        <div className="grid gap-1.5">
                            <Label htmlFor="invite-role">{t('members.role')}</Label>
                            <select
                                id="invite-role"
                                className="h-10 rounded-md border border-input bg-card px-3 text-sm"
                                value={form.role}
                                onChange={(e) => setForm({ ...form, role: e.target.value })}
                            >
                                {INVITE_ROLES.map((role) => (
                                    <option key={role} value={role}>
                                        {t(`roleNames.${role}`)}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <Button type="submit" disabled={submit.busy}>
                            {t('members.invite')}
                        </Button>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
