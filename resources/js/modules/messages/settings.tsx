import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { messagesApi, type Settings } from './api'

const DAYS = [1, 2, 3, 4, 5, 6, 7]

/** Office hours and parent ↔ teacher messages (messages.manage). */
export function SettingsCard() {
  const settings = useQuery({
    queryKey: ['messages', 'settings'],
    queryFn: messagesApi.settings,
  }).data
  return settings ? <SettingsForm initial={settings} /> : null
}

function SettingsForm({ initial }: { initial: Settings }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [form, setForm] = useState(initial)
  const [busy, setBusy] = useState(false)

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setBusy(true)
    try {
      setForm(await messagesApi.saveSettings(form))
      toast.success(t('messages.settings.saved'))
      void client.invalidateQueries({ queryKey: ['messages'] })
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form className='grid max-w-xl gap-4 rounded-lg border p-4' onSubmit={save}>
      <label className='flex items-center gap-3 text-sm'>
        <Switch
          checked={form.parent_teacher}
          onCheckedChange={(on) => setForm({ ...form, parent_teacher: on })}
          aria-label={t('messages.settings.teachers')}
        />
        {t('messages.settings.teachers')}
      </label>
      <fieldset className='grid gap-2'>
        <legend className='mb-1 text-sm font-medium'>
          {t('messages.settings.hours')}
        </legend>
        <div className='flex flex-wrap gap-3'>
          {DAYS.map((d) => (
            <label key={d} className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={form.days.includes(d)}
                onCheckedChange={(c) =>
                  setForm({
                    ...form,
                    days:
                      c === true
                        ? [...form.days, d].sort((a, b) => a - b)
                        : form.days.filter((x) => x !== d),
                  })
                }
              />
              {t(`messages.days.${d}`)}
            </label>
          ))}
        </div>
        <div className='flex flex-wrap gap-3'>
          <div className='grid gap-1'>
            <Label htmlFor='hours-from'>{t('messages.settings.from')}</Label>
            <Input
              id='hours-from'
              type='time'
              value={form.from}
              onChange={(e) => setForm({ ...form, from: e.target.value })}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='hours-to'>{t('messages.settings.to')}</Label>
            <Input
              id='hours-to'
              type='time'
              value={form.to}
              onChange={(e) => setForm({ ...form, to: e.target.value })}
            />
          </div>
        </div>
        <p className='text-xs text-muted-foreground'>
          {t('messages.settings.hoursHelp')}
        </p>
      </fieldset>
      <Button type='submit' className='w-fit' disabled={busy}>
        {t('messages.settings.save')}
      </Button>
    </form>
  )
}
