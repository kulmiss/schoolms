import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Link, useNavigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { post } from '@/lib/api'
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
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
} from '@/components/ui/form'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import { AuthLayout } from '../auth-layout'
import { TextField } from '../text-field'

function deviceTimezone(): string {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone
  } catch {
    return 'UTC'
  }
}

const schema = z.object({
  school_name: z.string().trim().min(2),
  name: z.string(),
  email: z.string(),
  password: z.string(),
  password_confirmation: z.string(),
  country: z.string().trim().length(2),
  currency: z.string().trim().length(3),
  timezone: z.string().trim().min(1),
  calendar: z.enum(['gregorian', 'ethiopian']),
})

type Values = z.infer<typeof schema>

/** A school signs itself up (starts on the Free plan). */
export function SignUp() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const me = useMe()
  const { setMe } = useSessionActions()
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      school_name: '',
      name: '',
      email: '',
      password: '',
      password_confirmation: '',
      country: '',
      currency: '',
      timezone: deviceTimezone(),
      calendar: 'gregorian',
    },
  })

  async function onSubmit(values: Values) {
    try {
      setMe(
        await post<Me>('/signup', {
          ...values,
          country: values.country.toUpperCase(),
          currency: values.currency.toUpperCase(),
        })
      )
      await navigate({ to: '/settings' })
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('signup.title')}</h1>
          </CardTitle>
          <CardDescription>
            {t('signup.subtitle')}{' '}
            {!me && (
              <>
                {t('auth.haveAccount')}{' '}
                <Link
                  to='/sign-in'
                  className='underline underline-offset-4 hover:text-primary'
                >
                  {t('auth.signIn')}
                </Link>
              </>
            )}
          </CardDescription>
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
                name='school_name'
                label={t('signup.schoolName')}
              />
              {!me && (
                <>
                  <TextField
                    control={form.control}
                    name='name'
                    label={t('signup.yourName')}
                    autoComplete='name'
                  />
                  <TextField
                    control={form.control}
                    name='email'
                    type='email'
                    label={t('signup.email')}
                    autoComplete='email'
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
              <div className='grid grid-cols-2 gap-3'>
                <TextField
                  control={form.control}
                  name='country'
                  label={t('signup.country')}
                  maxLength={2}
                  autoCapitalize='characters'
                />
                <TextField
                  control={form.control}
                  name='currency'
                  label={t('signup.currency')}
                  maxLength={3}
                  autoCapitalize='characters'
                />
              </div>
              <TextField
                control={form.control}
                name='timezone'
                label={t('signup.timezone')}
              />
              <FormField
                control={form.control}
                name='calendar'
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>{t('signup.calendar')}</FormLabel>
                    <FormControl>
                      <RadioGroup
                        className='flex gap-4'
                        value={field.value}
                        onValueChange={field.onChange}
                      >
                        {(['gregorian', 'ethiopian'] as const).map((c) => (
                          <FormItem key={c} className='flex items-center gap-2'>
                            <FormControl>
                              <RadioGroupItem value={c} />
                            </FormControl>
                            <FormLabel className='font-normal'>
                              {t(`signup.${c}`)}
                            </FormLabel>
                          </FormItem>
                        ))}
                      </RadioGroup>
                    </FormControl>
                  </FormItem>
                )}
              />
              <Button className='mt-2' disabled={form.formState.isSubmitting}>
                {t('signup.create')}
              </Button>
            </form>
          </Form>
        </CardContent>
      </Card>
    </AuthLayout>
  )
}
