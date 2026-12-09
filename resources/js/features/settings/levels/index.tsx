import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, post } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import { ContentSection } from '../components/content-section'
import { useSchool } from '../use-school'

const LEVELS = [
  'kg',
  'primary',
  'secondary',
  'tuition',
  'language',
  'computer',
  'skills',
]

export function SettingsLevels() {
  const { t } = useTranslation()
  const school = useSchool()
  const saved =
    (school.query.data?.settings['school.levels'] as string[] | undefined) ?? []
  const [levels, setLevels] = useState<string[] | null>(null)
  const current = levels ?? saved
  const [busy, setBusy] = useState(false)

  async function run(action: () => Promise<unknown>) {
    setBusy(true)
    try {
      await action()
      toast.success(t('app.saved'))
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <ContentSection
      title={t('settings.levelsTitle')}
      desc={t('settings.levelsDesc')}
    >
      <div className='space-y-6'>
        <div className='grid gap-3 sm:grid-cols-2'>
          {LEVELS.map((level) => (
            <div key={level} className='flex items-center gap-2'>
              <Checkbox
                id={`level-${level}`}
                checked={current.includes(level)}
                onCheckedChange={(v) =>
                  setLevels(
                    v === true
                      ? [...current, level]
                      : current.filter((l) => l !== level)
                  )
                }
              />
              <Label htmlFor={`level-${level}`} className='font-normal'>
                {t(`levels.${level}`)}
              </Label>
            </div>
          ))}
        </div>
        <div className='flex flex-wrap gap-2'>
          <Button
            disabled={busy}
            onClick={() =>
              void run(() => school.saveSettings({ 'school.levels': current }))
            }
          >
            {t('app.save')}
          </Button>
          {school.query.data && !school.query.data.setup_completed && (
            <Button
              variant='outline'
              disabled={busy}
              onClick={() =>
                void run(async () => {
                  await school.saveSettings({ 'school.levels': current })
                  await post('/school/setup/complete')
                  await school.query.refetch()
                })
              }
            >
              {t('settings.complete')}
            </Button>
          )}
        </div>
      </div>
    </ContentSection>
  )
}
