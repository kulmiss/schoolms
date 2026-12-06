import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, patch, post } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AdminPage } from './admin-page'

type HelperRole = 'support' | 'billing'
const HELPER_ROLES: HelperRole[] = ['support', 'billing']

interface Staff {
  id: string
  name: string
  email: string | null
  role: 'owner' | HelperRole
  two_factor: boolean
}

/** The owner's helpers (brief): support and billing, each only for their job. */
export function AdminStaff() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const staff = useQuery({
    queryKey: ['platform', 'staff'],
    queryFn: () => get<{ data: Staff[] }>('/platform/staff'),
  })

  const [removing, setRemoving] = useState<Staff | null>(null)

  const refresh = () =>
    client.invalidateQueries({ queryKey: ['platform', 'staff'] })

  async function act(work: () => Promise<unknown>) {
    try {
      await work()
      toast.success(t('app.saved'))
      await refresh()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  return (
    <AdminPage
      title={t('admin.staff.title')}
      description={t('admin.staff.description')}
    >
      <div className='grid grid-cols-1 gap-4 lg:grid-cols-2'>
        <Card className='min-w-0'>
          <CardHeader>
            <CardTitle>{t('admin.staff.list')}</CardTitle>
          </CardHeader>
          <CardContent>
            {!staff.data ? (
              <p role='status'>{t('app.loading')}</p>
            ) : (
              <ul className='divide-y'>
                {staff.data.data.map((s) => (
                  <li
                    key={s.id}
                    className='flex flex-wrap items-center justify-between gap-2 py-3'
                  >
                    <div className='min-w-0'>
                      <p className='font-medium'>
                        {s.name}{' '}
                        {!s.two_factor && (
                          <Badge variant='outline'>
                            {t('admin.staff.no2fa')}
                          </Badge>
                        )}
                      </p>
                      <p className='text-sm break-words text-muted-foreground'>
                        {s.email}
                      </p>
                    </div>
                    {s.role === 'owner' ? (
                      <Badge>{t('admin.staff.roles.owner')}</Badge>
                    ) : (
                      <div className='flex gap-2'>
                        <Select
                          value={s.role}
                          onValueChange={(role) =>
                            void act(() =>
                              patch(`/platform/staff/${s.id}`, { role })
                            )
                          }
                        >
                          <SelectTrigger
                            className='w-32'
                            aria-label={t('admin.staff.roleOf', {
                              name: s.name,
                            })}
                          >
                            <SelectValue />
                          </SelectTrigger>
                          <SelectContent>
                            {HELPER_ROLES.map((r) => (
                              <SelectItem key={r} value={r}>
                                {t(`admin.staff.roles.${r}`)}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                        <Button
                          size='sm'
                          variant='outline'
                          aria-label={t('admin.staff.removeName', {
                            name: s.name,
                          })}
                          onClick={() => setRemoving(s)}
                        >
                          {t('admin.staff.remove')}
                        </Button>
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
        <AddHelper onAdded={refresh} />
      </div>
      <Card>
        <CardHeader>
          <CardTitle>{t('admin.staff.rolesTitle')}</CardTitle>
        </CardHeader>
        <CardContent className='space-y-1 text-sm'>
          <p>{t('admin.staff.rolesHelp.support')}</p>
          <p>{t('admin.staff.rolesHelp.billing')}</p>
          <p className='text-muted-foreground'>
            {t('admin.staff.rolesHelp.log')}
          </p>
        </CardContent>
      </Card>
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(open) => !open && setRemoving(null)}
        title={t('admin.staff.remove')}
        desc={t('admin.staff.confirmRemove', { name: removing?.name ?? '' })}
        confirmText={t('admin.staff.remove')}
        destructive
        handleConfirm={() => {
          const person = removing
          setRemoving(null)
          if (person) void act(() => del(`/platform/staff/${person.id}`))
        }}
      />
    </AdminPage>
  )
}

function AddHelper({ onAdded }: { onAdded: () => Promise<unknown> }) {
  const { t } = useTranslation()
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [role, setRole] = useState<HelperRole>('support')
  const [saving, setSaving] = useState(false)
  const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())

  async function save() {
    setSaving(true)
    try {
      const result = await post<{ new_account: boolean }>('/platform/staff', {
        name: name.trim(),
        email: email.trim(),
        role,
      })
      toast.success(
        result.new_account ? t('admin.staff.invited') : t('admin.staff.added')
      )
      setName('')
      setEmail('')
      await onAdded()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card className='min-w-0'>
      <CardHeader>
        <CardTitle>{t('admin.staff.add')}</CardTitle>
        <p className='text-sm text-muted-foreground'>
          {t('admin.staff.addDesc')}
        </p>
      </CardHeader>
      <CardContent className='space-y-4'>
        <div className='space-y-2'>
          <Label htmlFor='helper-name'>{t('admin.staff.name')}</Label>
          <Input
            id='helper-name'
            value={name}
            maxLength={120}
            onChange={(e) => setName(e.target.value)}
          />
        </div>
        <div className='space-y-2'>
          <Label htmlFor='helper-email'>{t('admin.staff.email')}</Label>
          <Input
            id='helper-email'
            type='email'
            value={email}
            maxLength={190}
            onChange={(e) => setEmail(e.target.value)}
          />
        </div>
        <div className='space-y-2'>
          <Label htmlFor='helper-role'>{t('admin.staff.role')}</Label>
          <Select value={role} onValueChange={(v) => setRole(v as HelperRole)}>
            <SelectTrigger id='helper-role' className='w-40'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {HELPER_ROLES.map((r) => (
                <SelectItem key={r} value={r}>
                  {t(`admin.staff.roles.${r}`)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <Button
          onClick={() => void save()}
          disabled={saving || name.trim().length < 2 || !emailOk}
        >
          {t('admin.staff.add')}
        </Button>
      </CardContent>
    </Card>
  )
}
