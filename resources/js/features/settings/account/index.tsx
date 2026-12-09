import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
import { useMe } from '@/lib/session'
import { Button } from '@/components/ui/button'
import { Form } from '@/components/ui/form'
import { Separator } from '@/components/ui/separator'
import { TextField } from '@/features/auth/text-field'
import { ContentSection } from '../components/content-section'

const schema = z.object({
  current_password: z.string(),
  password: z.string().min(8),
  password_confirmation: z.string(),
})

export function SettingsAccount() {
  const { t } = useTranslation()
  const me = useMe()
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: {
      current_password: '',
      password: '',
      password_confirmation: '',
    },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      await post('/auth/password', values)
      toast.success(t('password.changed'))
      form.reset()
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  const rows = [
    [t('signup.yourName'), me?.user.name],
    [t('signup.email'), me?.user.email],
    [t('auth.username'), me?.user.username],
    [t('members.phone'), me?.user.phone],
  ].filter(([, value]) => value)

  return (
    <ContentSection
      title={t('settings.accountTitle')}
      desc={t('settings.accountDesc')}
    >
      <div className='space-y-6'>
        <dl className='grid gap-2 text-sm'>
          {rows.map(([label, value]) => (
            <div key={label} className='flex gap-2'>
              <dt className='w-36 text-muted-foreground'>{label}</dt>
              <dd className='font-medium'>{value}</dd>
            </div>
          ))}
        </dl>
        <Separator />
        <Form {...form}>
          <form
            onSubmit={form.handleSubmit(onSubmit)}
            className='space-y-4'
            noValidate
          >
            <h2 className='font-medium'>{t('password.change')}</h2>
            <TextField
              control={form.control}
              name='current_password'
              type='password'
              label={t('password.current')}
              autoComplete='current-password'
            />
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
            <Button disabled={form.formState.isSubmitting}>
              {t('app.save')}
            </Button>
          </form>
        </Form>
      </div>
    </ContentSection>
  )
}
