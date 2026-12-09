import { useState } from 'react'
import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Link } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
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
import { Form } from '@/components/ui/form'
import { AuthLayout } from '../auth-layout'
import { TextField } from '../text-field'

const schema = z.object({ email: z.email() })

export function ForgotPassword() {
  const { t } = useTranslation()
  const [sent, setSent] = useState<string | null>(null)
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { email: '' },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      setSent(
        (await post<{ message: string }>('/auth/forgot-password', values))
          .message
      )
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('auth.forgotTitle')}</h1>
          </CardTitle>
          <CardDescription>{t('auth.forgotHelp')}</CardDescription>
        </CardHeader>
        <CardContent className='grid gap-3'>
          {sent && (
            <Alert role='status'>
              <AlertDescription>{sent}</AlertDescription>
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
                name='email'
                type='email'
                label={t('signup.email')}
                autoComplete='email'
              />
              <Button disabled={form.formState.isSubmitting}>
                {t('auth.sendLink')}
              </Button>
            </form>
          </Form>
        </CardContent>
        <CardFooter>
          <Link
            to='/sign-in'
            className='text-sm underline underline-offset-4 hover:text-primary'
          >
            {t('auth.signIn')}
          </Link>
        </CardFooter>
      </Card>
    </AuthLayout>
  )
}
