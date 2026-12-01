import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Link, useNavigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
import { useSessionActions } from '@/lib/session'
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
import { AuthLayout } from '../auth-layout'
import { TextField } from '../text-field'

const schema = z.object({
  username: z.string().trim().min(1),
  pin: z.string().regex(/^\d{4,8}$/),
})

/** Young students: username + PIN made by the school. */
export function PinSignIn() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { setMe } = useSessionActions()
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { username: '', pin: '' },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      setMe(await post<Me>('/auth/pin-login', values))
      await navigate({ to: '/', replace: true })
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('auth.pinTitle')}</h1>
          </CardTitle>
          <CardDescription>{t('auth.pinHelp')}</CardDescription>
        </CardHeader>
        <CardContent>
          <Form {...form}>
            <form
              onSubmit={form.handleSubmit(onSubmit)}
              className='grid gap-3'
              noValidate
            >
              <TextField
                control={form.control}
                name='username'
                label={t('auth.username')}
                autoComplete='username'
                autoCapitalize='none'
              />
              <TextField
                control={form.control}
                name='pin'
                type='password'
                label={t('auth.pin')}
                inputMode='numeric'
                maxLength={8}
                autoComplete='current-password'
              />
              <Button className='mt-2' disabled={form.formState.isSubmitting}>
                {t('auth.signIn')}
              </Button>
              <Button variant='link' asChild>
                <Link to='/sign-in'>{t('auth.signIn')}</Link>
              </Button>
            </form>
          </Form>
        </CardContent>
      </Card>
    </AuthLayout>
  )
}
