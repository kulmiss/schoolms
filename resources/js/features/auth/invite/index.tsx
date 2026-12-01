import { useState } from 'react'
import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { get, post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
import { useMe, useSessionActions } from '@/lib/session'
import type { Me } from '@/lib/types'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Form } from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { AuthLayout } from '../auth-layout'
import { TextField } from '../text-field'

interface InvitationInfo {
  school: string
  name: string
  email: string | null
  existing_account: boolean
}

/** /invite/<token>: the link from the invitation email. */
export function InviteWithToken() {
  const { token } = useParams({ from: '/(auth)/invite/$token' })
  return <Invite token={token} />
}

/** Open an invitation by link (/invite/<token>) or by typing the code (/invite). */
export function Invite({ token }: { token?: string }) {
  const { t } = useTranslation()
  const [code, setCode] = useState('')
  const [entered, setEntered] = useState(token ?? '')

  if (!entered) {
    return (
      <AuthLayout>
        <Card className='gap-4'>
          <CardHeader>
            <CardTitle className='text-lg tracking-tight'>
              <h1>{t('invite.title')}</h1>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <form
              className='grid gap-3'
              onSubmit={(e) => {
                e.preventDefault()
                setEntered(code.trim())
              }}
            >
              <div className='grid gap-2'>
                <Label htmlFor='invite-code'>{t('invite.code')}</Label>
                <Input
                  id='invite-code'
                  autoCapitalize='characters'
                  value={code}
                  onChange={(e) => setCode(e.target.value)}
                  required
                />
              </div>
              <Button type='submit'>{t('auth.verify')}</Button>
            </form>
          </CardContent>
        </Card>
      </AuthLayout>
    )
  }

  return <AcceptInvitation tokenOrCode={entered} />
}

const schema = z.object({
  name: z.string(),
  username: z.string(),
  password: z.string(),
  password_confirmation: z.string(),
})

function AcceptInvitation({ tokenOrCode }: { tokenOrCode: string }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const me = useMe()
  const { setMe } = useSessionActions()
  const info = useQuery({
    queryKey: ['invitation', tokenOrCode],
    queryFn: () =>
      get<InvitationInfo>(`/invitations/${encodeURIComponent(tokenOrCode)}`),
    retry: false,
  })
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    values: {
      name: info.data?.name ?? '',
      username: '',
      password: '',
      password_confirmation: '',
    },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      setMe(
        await post<Me>('/invitations/accept', {
          invitation: tokenOrCode,
          ...values,
        })
      )
      await navigate({ to: '/', replace: true })
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  if (info.isLoading) {
    return (
      <AuthLayout>
        <p role='status' className='text-center text-muted-foreground'>
          {t('app.loading')}
        </p>
      </AuthLayout>
    )
  }

  if (!info.data) {
    return (
      <AuthLayout>
        <Card>
          <CardHeader>
            <CardTitle>
              <h1>{t('invite.invalid')}</h1>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <Button asChild variant='outline'>
              <Link to='/sign-in'>{t('auth.signIn')}</Link>
            </Button>
          </CardContent>
        </Card>
      </AuthLayout>
    )
  }

  const needsSignIn = !me && info.data.existing_account

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('invite.joinTitle', { school: info.data.school })}</h1>
          </CardTitle>
          <CardDescription>{info.data.name}</CardDescription>
        </CardHeader>
        <CardContent>
          {needsSignIn ? (
            <div className='grid gap-3'>
              <p>{t('invite.signInFirst')}</p>
              <Button asChild>
                <Link to='/sign-in'>{t('auth.signIn')}</Link>
              </Button>
            </div>
          ) : (
            <Form {...form}>
              <form
                onSubmit={form.handleSubmit(onSubmit)}
                className='grid gap-3'
                noValidate
              >
                {!me && (
                  <>
                    <TextField
                      control={form.control}
                      name='name'
                      label={t('signup.yourName')}
                    />
                    <TextField
                      control={form.control}
                      name='username'
                      label={t('auth.username')}
                      autoCapitalize='none'
                    />
                    <TextField
                      control={form.control}
                      name='password'
                      type='password'
                      label={t('auth.password')}
                      autoComplete='new-password'
                    />
                    <TextField
                      control={form.control}
                      name='password_confirmation'
                      type='password'
                      label={t('auth.confirmPassword')}
                      autoComplete='new-password'
                    />
                  </>
                )}
                <Button disabled={form.formState.isSubmitting}>
                  {t('invite.accept')}
                </Button>
              </form>
            </Form>
          )}
        </CardContent>
      </Card>
    </AuthLayout>
  )
}
