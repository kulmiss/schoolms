import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import {
  Form,
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { ContentSection } from '../components/content-section'
import { useSchool } from '../use-school'

const IDLE = [0, 5, 10, 15, 30, 60, 120, 240, 480]

const schema = z.object({
  require_two_factor: z.boolean(),
  idle_minutes: z.number(),
  id_mode: z.enum(['auto', 'manual']),
  id_format: z.string().trim().min(1).max(40),
})

type Values = z.infer<typeof schema>

/** Maps server keys (students.id_format) to this form's fields. */
const SERVER_FIELDS: Record<string, keyof Values> = {
  'security.require_two_factor_staff': 'require_two_factor',
  'security.staff_idle_minutes': 'idle_minutes',
  'students.id_mode': 'id_mode',
  'students.id_format': 'id_format',
}

export function SettingsSchoolSecurity() {
  const { t } = useTranslation()
  const school = useSchool()
  const s = school.query.data?.settings

  return (
    <ContentSection
      title={t('settings.securityTitle')}
      desc={t('settings.securityDesc')}
    >
      {s ? (
        <SecurityForm
          initial={{
            require_two_factor: s['security.require_two_factor_staff'] === true,
            idle_minutes: Number(s['security.staff_idle_minutes'] ?? 0),
            id_mode: s['students.id_mode'] === 'manual' ? 'manual' : 'auto',
            id_format: String(s['students.id_format'] ?? ''),
          }}
          save={school.saveSettings}
        />
      ) : (
        <p role='status'>{t('app.loading')}</p>
      )}
    </ContentSection>
  )
}

function SecurityForm({
  initial,
  save,
}: {
  initial: Values
  save: (settings: Record<string, unknown>) => Promise<unknown>
}) {
  const { t } = useTranslation()
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: initial,
  })

  async function onSubmit(v: Values) {
    try {
      await save({
        'security.require_two_factor_staff': v.require_two_factor,
        'security.staff_idle_minutes': v.idle_minutes,
        'students.id_mode': v.id_mode,
        'students.id_format': v.id_format,
      })
      toast.success(t('app.saved'))
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) {
        for (const [key, messages] of Object.entries(e.errors)) {
          const field = SERVER_FIELDS[key]
          if (field) form.setError(field, { message: messages[0] })
        }
        return
      }
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  return (
    <Form {...form}>
      <form
        onSubmit={form.handleSubmit(onSubmit)}
        className='space-y-6'
        noValidate
      >
        <FormField
          control={form.control}
          name='require_two_factor'
          render={({ field }) => (
            <FormItem className='flex flex-row items-center justify-between rounded-lg border p-4'>
              <FormLabel>{t('settings.requireTwoFactor')}</FormLabel>
              <FormControl>
                <Switch
                  checked={field.value}
                  onCheckedChange={field.onChange}
                />
              </FormControl>
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name='idle_minutes'
          render={({ field }) => (
            <FormItem>
              <FormLabel>{t('settings.idle')}</FormLabel>
              <Select
                value={String(field.value)}
                onValueChange={(v) => field.onChange(Number(v))}
              >
                <FormControl>
                  <SelectTrigger className='w-full'>
                    <SelectValue />
                  </SelectTrigger>
                </FormControl>
                <SelectContent>
                  {IDLE.map((m) => (
                    <SelectItem key={m} value={String(m)}>
                      {m === 0
                        ? t('settings.off')
                        : t('settings.minutes', { count: m })}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name='id_mode'
          render={({ field }) => (
            <FormItem>
              <FormLabel>{t('settings.idMode')}</FormLabel>
              <Select value={field.value} onValueChange={field.onChange}>
                <FormControl>
                  <SelectTrigger className='w-full'>
                    <SelectValue />
                  </SelectTrigger>
                </FormControl>
                <SelectContent>
                  <SelectItem value='auto'>{t('settings.idAuto')}</SelectItem>
                  <SelectItem value='manual'>
                    {t('settings.idManual')}
                  </SelectItem>
                </SelectContent>
              </Select>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name='id_format'
          render={({ field }) => (
            <FormItem>
              <FormLabel>{t('settings.studentId')}</FormLabel>
              <FormControl>
                <Input {...field} />
              </FormControl>
              <FormDescription>{t('settings.idHint')}</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
        <Button disabled={form.formState.isSubmitting}>{t('app.save')}</Button>
      </form>
    </Form>
  )
}
