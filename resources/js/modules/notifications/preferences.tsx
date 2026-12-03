import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { ContentSection } from '@/features/settings/components/content-section'
import { type ChannelKey, notificationsApi } from './api'
import { pushIsOn, pushSupported, turnPushOff, turnPushOn } from './push'

const CHANNELS: ChannelKey[] = ['app', 'push', 'email', 'sms', 'whatsapp']

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Push on this phone or computer: on or off (the browser asks the person itself). */
export function PushCard() {
  const { t } = useTranslation()
  const prefs = useQuery({
    queryKey: ['notifications', 'preferences'],
    queryFn: notificationsApi.preferences,
  })
  const [on, setOn] = useState<boolean | null>(null)
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    let live = true
    void pushIsOn().then((v) => live && setOn(v))
    return () => {
      live = false
    }
  }, [])

  const data = prefs.data
  if (
    !data ||
    !data.school_channels.includes('push') ||
    data.push_key === '' ||
    on === null
  )
    return null

  if (!pushSupported())
    return (
      <p className='text-sm text-muted-foreground'>
        {t('notifications.push.notHere')}
      </p>
    )

  async function toggle() {
    setBusy(true)
    try {
      if (on) {
        await turnPushOff()
        setOn(false)
      } else {
        const yes = await turnPushOn(data!.push_key)
        setOn(yes)
        if (!yes) toast.error(t('notifications.push.blocked'))
      }
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className='flex flex-wrap items-center gap-3 rounded-lg border p-3 text-sm'>
      <span className='me-auto'>
        {on ? t('notifications.push.on') : t('notifications.push.off')}
      </span>
      <Button
        size='sm'
        variant={on ? 'outline' : 'default'}
        disabled={busy}
        onClick={() => void toggle()}
      >
        {on ? t('notifications.push.turnOff') : t('notifications.push.turnOn')}
      </Button>
    </div>
  )
}

/** My choices: for each kind, which channels (the app is always on). */
export function SettingsNotifications() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const prefs = useQuery({
    queryKey: ['notifications', 'preferences'],
    queryFn: notificationsApi.preferences,
  })
  const [busy, setBusy] = useState(false)
  const data = prefs.data
  const shown = data
    ? CHANNELS.filter((c) => data.school_channels.includes(c))
    : []

  async function set(type: string, channel: ChannelKey, enabled: boolean) {
    setBusy(true)
    try {
      await notificationsApi.setPreference(type, channel, enabled)
      await client.invalidateQueries({
        queryKey: ['notifications', 'preferences'],
      })
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <ContentSection
      title={t('notifications.settings.title')}
      desc={t('notifications.settings.description')}
    >
      <div className='grid gap-4'>
        <PushCard />
        {data && data.data.length === 0 && (
          <p className='text-sm text-muted-foreground'>
            {t('notifications.settings.none')}
          </p>
        )}
        {data && data.data.length > 0 && (
          <div className='overflow-x-auto rounded-md border'>
            <table className='w-full border-collapse text-sm'>
              <caption className='sr-only'>
                {t('notifications.settings.title')}
              </caption>
              <thead>
                <tr className='border-b'>
                  <th scope='col' className='p-2 text-start'>
                    {t('notifications.settings.kind')}
                  </th>
                  {shown.map((c) => (
                    <th key={c} scope='col' className='p-2 text-center'>
                      {t(`notifications.channels.${c}`)}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {data.data.map((row) => (
                  <tr key={row.type} className='border-b last:border-0'>
                    <th scope='row' className='p-2 text-start font-normal'>
                      {t(row.label)}
                    </th>
                    {shown.map((c) => (
                      <td key={c} className='p-2 text-center'>
                        {c in row.channels ? (
                          <Checkbox
                            aria-label={t('notifications.settings.cell', {
                              kind: t(row.label),
                              channel: t(`notifications.channels.${c}`),
                            })}
                            checked={row.channels[c] === true}
                            disabled={c === 'app' || busy}
                            onCheckedChange={(v) =>
                              void set(row.type, c, v === true)
                            }
                          />
                        ) : (
                          <span className='text-muted-foreground'>—</span>
                        )}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <p className='text-xs text-muted-foreground'>
          {t('notifications.settings.help')}
        </p>
      </div>
    </ContentSection>
  )
}
