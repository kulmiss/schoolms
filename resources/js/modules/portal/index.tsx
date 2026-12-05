import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Switch } from '@/components/ui/switch'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { GettingStarted } from '@/features/onboarding/getting-started'
import { type PortalCardData, portalApi } from './api'
import { MyRequests } from './requests'

const SIMPLE_KEY = 'schoolms.portal-simple'
const CHILD_KEY = 'schoolms.portal-child'
/** Simple mode shows only these, one line each (D135). */
const ESSENTIALS = [
  'attendance.child',
  'fees.child',
  'exams.child',
  'notices.home',
]

function stored(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

function store(key: string, value: string) {
  try {
    localStorage.setItem(key, value)
  } catch {
    // Private browsing: the choice lasts until the page closes.
  }
}

const TONES = {
  good: 'text-emerald-700 dark:text-emerald-400',
  bad: 'text-destructive',
  muted: 'text-muted-foreground',
}

export function PortalCardView({
  card,
  simple,
}: {
  card: PortalCardData
  simple: boolean
}) {
  const { t } = useTranslation()
  const lines = simple ? card.lines.slice(0, 1) : card.lines
  return (
    <section
      className={cn(
        'grid min-w-0 content-start gap-2 rounded-lg border p-4',
        simple && 'gap-3 p-5'
      )}
      aria-label={t(card.title)}
    >
      <h2 className={cn('font-medium', simple && 'text-xl')}>
        {t(card.title)}
      </h2>
      <dl className='grid gap-1'>
        {lines.map((line, i) => (
          <div
            key={i}
            className={cn(
              'flex min-w-0 flex-wrap justify-between gap-x-3',
              simple ? 'text-lg' : 'text-sm'
            )}
          >
            <dt className='text-muted-foreground'>{t(line.label)}</dt>
            <dd
              className={cn(
                'font-medium [overflow-wrap:anywhere]',
                line.tone && TONES[line.tone]
              )}
            >
              {line.value_key ? t(line.value_key) : line.value}
            </dd>
          </div>
        ))}
      </dl>
      {card.note && (
        <p className={cn('text-destructive', simple ? 'text-base' : 'text-sm')}>
          {t(card.note)}
        </p>
      )}
      {card.link && !simple && (
        <Button asChild variant='outline' size='sm' className='w-fit'>
          <Link to={card.link}>{t('portal.more')}</Link>
        </Button>
      )}
    </section>
  )
}

/** The parent portal: my children and what the school says about each (D135). */
export function PortalPage() {
  const { t } = useTranslation()
  const home = useQuery({
    queryKey: ['portal', 'home'],
    queryFn: portalApi.home,
  }).data
  const [simple, setSimple] = useState(() => stored(SIMPLE_KEY) === '1')
  const [chosen, setChosen] = useState(() => stored(CHILD_KEY))
  const child =
    home?.children.find((c) => c.id === chosen) ?? home?.children[0] ?? null
  const cards = useQuery({
    queryKey: ['portal', 'child', child?.id],
    queryFn: () => portalApi.child(child?.id ?? ''),
    enabled: child !== null,
  }).data?.cards

  const pick = (id: string) => {
    setChosen(id)
    store(CHILD_KEY, id)
  }
  const visible = (list: PortalCardData[] | undefined) =>
    (list ?? []).filter((c) => !simple || ESSENTIALS.includes(c.key))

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
            title={t('portal.title')}
            description={t('portal.description')}
          />
          <label className='flex items-center gap-2 text-sm'>
            <Switch
              checked={simple}
              onCheckedChange={(on) => {
                setSimple(on)
                store(SIMPLE_KEY, on ? '1' : '0')
              }}
              aria-label={t('portal.simple')}
            />
            {t('portal.simple')}
          </label>
        </div>
        {!simple && <GettingStarted />}
        {home && home.children.length === 0 && (
          <p className='text-muted-foreground'>{t('portal.noChildren')}</p>
        )}
        {home && home.children.length > 1 && (
          <div
            className='flex flex-wrap gap-2'
            role='group'
            aria-label={t('portal.children')}
          >
            {home.children.map((c) => (
              <Button
                key={c.id}
                variant={c.id === child?.id ? 'default' : 'outline'}
                size={simple ? 'lg' : 'default'}
                aria-pressed={c.id === child?.id}
                onClick={() => pick(c.id)}
              >
                {c.name}
              </Button>
            ))}
          </div>
        )}
        {child && (
          <p className='text-muted-foreground'>
            {child.place
              ? t('portal.childIn', { name: child.name, place: child.place })
              : child.name}
          </p>
        )}
        <div className='grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3'>
          {visible(cards).map((card) => (
            <PortalCardView key={card.key} card={card} simple={simple} />
          ))}
          {visible(home?.cards).map((card) => (
            <PortalCardView key={card.key} card={card} simple={simple} />
          ))}
        </div>
        {home && <MyRequests kids={home.children} />}
      </Main>
    </>
  )
}
