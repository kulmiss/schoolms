import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useNavigate, useSearch } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Form } from '@/components/ui/form'
import { AuthLayout } from '../auth-layout'
import { TextField } from '../text-field'

const schema = z.object({
  password: z.string().min(8),
  password_confirmation: z.string(),
  email: z.string().optional(),
})

export function ResetPassword() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { token, email } = useSearch({ from: '/(auth)/reset-password' })
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { password: '', password_confirmation: '' },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      await post('/auth/reset-password', {
        ...values,
        token: token ?? '',
        email: email ?? '',
      })
      toast.success(t('password.changed'))
      await navigate({ to: '/sign-in' })
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('auth.resetTitle')}</h1>
          </CardTitle>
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
                name='password'
                type='password'
                label={t('auth.newPassword')}
                autoComplete='new-password'
              />
              <TextField
                control={form.control}
                name='password_confirmation'
                type='password'
                label={t('auth.confirmPassword')}
                autoComplete='new-password'
              />
              {form.formState.errors.email && (
                <p role='alert' className='text-sm text-destructive'>
                  {form.formState.errors.email.message}
                </p>
              )}
              <Button disabled={form.formState.isSubmitting}>
                {t('app.save')}
              </Button>
            </form>
          </Form>
        </CardContent>
      </Card>
    </AuthLayout>
  )
}
