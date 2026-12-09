import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'
import { Switch } from '@/components/ui/switch'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { GettingStarted } from '@/features/onboarding/getting-started'
import { portalApi } from './api'
import { PortalCardView } from './index'

const SIMPLE_KEY = 'schoolms.portal-simple'

/** /portal/me — a student's own page: today's lessons, attendance, results, notices, events. */
export function MePage() {
  const { t } = useTranslation()
  const data = useQuery({
    queryKey: ['portal', 'me'],
    queryFn: portalApi.me,
  }).data
  const [simple, setSimple] = useState(() => {
    try {
      return localStorage.getItem(SIMPLE_KEY) === '1'
    } catch {
      return false
    }
  })

  return (
    <>
      <AppHeader />
      <Main
        className={cn(
          'flex flex-1 flex-col gap-4 sm:gap-6',
          simple && 'text-lg'
        )}
      >
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('portal.meTitle')}
            description={t('portal.meDescription')}
          />
          <label className='flex items-center gap-2 text-sm'>
            <Switch
              checked={simple}
              onCheckedChange={(on) => {
                setSimple(on)
                try {
                  localStorage.setItem(SIMPLE_KEY, on ? '1' : '0')
                } catch {
                  // Private browsing: the choice lasts until the page closes.
                }
              }}
              aria-label={t('portal.simple')}
            />
            {t('portal.simple')}
          </label>
        </div>
        {!simple && <GettingStarted />}
        {data && data.student === null && (
          <p className='text-muted-foreground'>{t('portal.notStudent')}</p>
        )}
        {data?.student && (
          <p className='text-muted-foreground'>
            {data.student.place
              ? t('portal.childIn', {
                  name: data.student.name,
                  place: data.student.place,
                })
              : data.student.name}
          </p>
        )}
        <div className='grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3'>
          {data?.cards.map((card) => (
            <PortalCardView key={card.key} card={card} simple={simple} />
          ))}
        </div>
      </Main>
    </>
  )
}
