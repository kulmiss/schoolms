import { z } from 'zod'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Navigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { showServerErrors } from '@/lib/forms'
import { useCan } from '@/lib/session'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { TextField } from '@/features/auth/text-field'
import { ContentSection } from '../components/content-section'
import { type SchoolData, useSchool } from '../use-school'
import { SchoolBrand } from './brand'

const DATE_FORMATS = ['DD/MM/YYYY', 'MM/DD/YYYY', 'YYYY-MM-DD', 'DD.MM.YYYY']

const schema = z.object({
  name: z.string().trim().min(2).max(120),
  country: z.string().trim().length(2),
  currency: z.string().trim().length(3),
  timezone: z.string().trim().min(1),
  calendar: z.enum(['gregorian', 'ethiopian']),
  date_format: z.string(),
  week_start: z.number().int().min(0).max(6),
  weekend_days: z.array(z.number().int().min(0).max(6)).max(3),
})

export function SettingsSchool() {
  const { t } = useTranslation()
  const can = useCan()
  const allowed = can('school.settings.manage')
  const school = useSchool(allowed)

  if (!allowed) return <Navigate to='/settings/account' />

  return (
    <ContentSection
      title={t('settings.schoolTitle')}
      desc={t('settings.schoolDesc')}
    >
      {school.query.data ? (
        <>
          <SchoolForm school={school.query.data} save={school.saveBasics} />
          <SchoolBrand school={school.query.data} save={school.saveBasics} />
        </>
      ) : (
        <p role='status'>{t('app.loading')}</p>
      )}
    </ContentSection>
  )
}

function SchoolForm({
  school,
  save,
}: {
  school: SchoolData
  save: (v: Partial<SchoolData>) => Promise<unknown>
}) {
  const { t } = useTranslation()
  const days = t('settings.days', { returnObjects: true }) as string[]
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: school.name,
      country: school.country ?? '',
      currency: school.currency,
      timezone: school.timezone,
      calendar: school.calendar,
      date_format: school.date_format,
      week_start: school.week_start,
      weekend_days: school.weekend_days,
    },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      await save({
        ...values,
        country: values.country.toUpperCase(),
        currency: values.currency.toUpperCase(),
      })
      toast.success(t('app.saved'))
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  const weekend = useWatch({ control: form.control, name: 'weekend_days' })

  return (
    <Form {...form}>
      <form
        onSubmit={form.handleSubmit(onSubmit)}
        className='space-y-6'
        noValidate
      >
        <TextField
          control={form.control}
          name='name'
          label={t('settings.name')}
        />
        <div className='grid grid-cols-2 gap-4'>
          <TextField
            control={form.control}
            name='country'
            label={t('settings.country')}
            maxLength={2}
          />
          <TextField
            control={form.control}
            name='currency'
            label={t('settings.currency')}
            maxLength={3}
          />
        </div>
        <TextField
          control={form.control}
          name='timezone'
          label={t('settings.timezone')}
        />
        <div className='grid gap-4 sm:grid-cols-2'>
          <FormField
            control={form.control}
            name='calendar'
            render={({ field }) => (
              <FormItem>
                <FormLabel>{t('signup.calendar')}</FormLabel>
                <Select value={field.value} onValueChange={field.onChange}>
                  <FormControl>
                    <SelectTrigger className='w-full'>
                      <SelectValue />
                    </SelectTrigger>
                  </FormControl>
                  <SelectContent>
                    <SelectItem value='gregorian'>
                      {t('signup.gregorian')}
                    </SelectItem>
                    <SelectItem value='ethiopian'>
                      {t('signup.ethiopian')}
                    </SelectItem>
                  </SelectContent>
                </Select>
                <FormMessage />
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name='date_format'
            render={({ field }) => (
              <FormItem>
                <FormLabel>{t('settings.dateFormat')}</FormLabel>
                <Select value={field.value} onValueChange={field.onChange}>
                  <FormControl>
                    <SelectTrigger className='w-full'>
                      <SelectValue />
                    </SelectTrigger>
                  </FormControl>
                  <SelectContent>
                    {DATE_FORMATS.map((f) => (
                      <SelectItem key={f} value={f}>
                        {f}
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
            name='week_start'
            render={({ field }) => (
              <FormItem>
                <FormLabel>{t('settings.weekStart')}</FormLabel>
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
                    {days.map((day, index) => (
                      <SelectItem key={day} value={String(index)}>
                        {day}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <FormMessage />
              </FormItem>
            )}
          />
        </div>
        <fieldset className='grid gap-2'>
          <legend className='mb-2 text-sm font-medium'>
            {t('settings.weekend')}
          </legend>
          <div className='flex flex-wrap gap-4'>
            {days.map((day, index) => (
              <div key={day} className='flex items-center gap-2'>
                <Checkbox
                  id={`weekend-${index}`}
                  checked={weekend.includes(index)}
                  onCheckedChange={(v) =>
                    form.setValue(
                      'weekend_days',
                      v === true
                        ? [...weekend, index]
                        : weekend.filter((d) => d !== index)
                    )
                  }
                />
                <Label htmlFor={`weekend-${index}`} className='font-normal'>
                  {day}
                </Label>
              </div>
            ))}
          </div>
          {form.formState.errors.weekend_days && (
            <p role='alert' className='text-sm text-destructive'>
              {form.formState.errors.weekend_days.message}
            </p>
          )}
        </fieldset>
        <Button disabled={form.formState.isSubmitting}>{t('app.save')}</Button>
      </form>
    </Form>
  )
}
