import { z } from 'zod'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Link, useNavigate, useSearch } from '@tanstack/react-router'
import { Loader2, LogIn } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
import { useSessionActions } from '@/lib/session'
import type { LoginResult, Me } from '@/lib/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Form } from '@/components/ui/form'
import { Label } from '@/components/ui/label'
import { AuthLayout } from '../auth-layout'
import { TextField } from '../text-field'

const KNOWN_ERRORS = [
  'google_off',
  'google_failed',
  'google_unverified',
  'no_account',
  'verify_failed',
]

const schema = z.object({
  login: z.string().trim().min(1),
  password: z.string().min(1),
  remember: z.boolean(),
})

export function SignIn() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { error, redirect, login } = useSearch({ from: '/(auth)/sign-in' })
  const { setMe } = useSessionActions()
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { login: login ?? '', password: '', remember: true },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      const result = await post<LoginResult>('/auth/login', values)
      if (result.two_factor) {
        await navigate({ to: '/two-factor' })
        return
      }
      setMe(result as Me)
      await navigate({ to: redirect ?? '/', replace: true })
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('auth.signInTitle')}</h1>
          </CardTitle>
          <CardDescription>
            {t('auth.signInHelp')}{' '}
            <Link
              to='/sign-up'
              className='text-nowrap underline underline-offset-4 hover:text-primary'
            >
              {t('auth.startFree')}
            </Link>
          </CardDescription>
        </CardHeader>
        <CardContent className='grid gap-4'>
          {error && KNOWN_ERRORS.includes(error) && (
            <Alert variant='destructive' role='alert'>
              <AlertDescription>{t(`auth.errors.${error}`)}</AlertDescription>
            </Alert>
          )}
          <Form {...form}>
            <form
              onSubmit={form.handleSubmit(onSubmit)}
              className='grid gap-3'
              noValidate
            >
              <TextField
                control={form.control}
                name='login'
                label={t('auth.login')}
                description={t('auth.loginHint')}
                autoComplete='username'
                autoCapitalize='none'
              />
              <div className='grid gap-1'>
                <TextField
                  control={form.control}
                  name='password'
                  type='password'
                  label={t('auth.password')}
                  autoComplete='current-password'
                />
                <Link
                  to='/forgot-password'
                  className='justify-self-end text-sm font-medium text-muted-foreground hover:opacity-75'
                >
                  {t('auth.forgot')}
                </Link>
              </div>
              <div className='flex items-center gap-2'>
                <Checkbox
                  id='remember'
                  checked={useWatch({
                    control: form.control,
                    name: 'remember',
                  })}
                  onCheckedChange={(v) => form.setValue('remember', v === true)}
                />
                <Label htmlFor='remember'>{t('auth.remember')}</Label>
              </div>
              <Button className='mt-2' disabled={form.formState.isSubmitting}>
                {form.formState.isSubmitting ? (
                  <Loader2 className='animate-spin' />
                ) : (
                  <LogIn />
                )}
                {t('auth.signIn')}
              </Button>
            </form>
          </Form>
          <Button variant='outline' asChild>
            <a href='/auth/google/redirect'>{t('auth.google')}</a>
          </Button>
          <Button variant='link' asChild>
            <Link to='/pin'>{t('auth.pinLink')}</Link>
          </Button>
        </CardContent>
        <CardFooter>
          <p className='text-center text-xs text-muted-foreground'>
            {t('auth.terms')}
          </p>
        </CardFooter>
      </Card>
    </AuthLayout>
  )
}
