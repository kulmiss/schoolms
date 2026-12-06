import { useQuery } from '@tanstack/react-query'
import { Link, Navigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { get } from '@/lib/api'
import { useCan, useMe } from '@/lib/session'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { GettingStarted } from '@/features/onboarding/getting-started'
import { WidgetCard, type Widget } from './widgets'

export function Dashboard() {
  const { t } = useTranslation()
  const me = useMe()
  const can = useCan()
  const canSettings = can('school.settings.manage')
  const school = useQuery({
    queryKey: ['school'],
    queryFn: () => get<{ setup_completed: boolean }>('/school'),
    enabled: canSettings,
  })
  const board = useQuery({
    queryKey: ['dashboard'],
    queryFn: () => get<{ currency: string; widgets: Widget[] }>('/dashboard'),
    // Fresh enough for a home page; today's numbers come back every 5 minutes while it is open.
    staleTime: 60_000,
    refetchInterval: 300_000,
    enabled: me?.school !== undefined && me?.school !== null,
  })
  const widgets = board.data?.widgets ?? []
  // Families only: the owner holds every right (portal ones too) but stays on the dashboard.
  const granted = me?.access?.is_owner ? [] : (me?.access?.permissions ?? [])
  // Insights and number boxes across the page; charts two by two on wide screens.
  const stats = widgets.filter((w) => w.kind === 'stats' || w.kind === 'list')
  const charts = widgets.filter((w) => w.kind !== 'stats' && w.kind !== 'list')

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('home.welcome', { name: me?.user.name ?? '' })}
          description={t('home.description')}
        />
        {canSettings && school.data && !school.data.setup_completed && (
          <Card className='border-primary/40'>
            <CardHeader>
              <CardTitle>{t('home.setupTitle')}</CardTitle>
              <CardDescription>{t('home.setupHelp')}</CardDescription>
            </CardHeader>
            <CardContent>
              <Button asChild>
                <Link to='/setup'>{t('home.setupCta')}</Link>
              </Button>
            </CardContent>
          </Card>
        )}
        <GettingStarted />
        {board.isPending && board.fetchStatus !== 'idle' ? (
          <div
            className='grid grid-cols-1 gap-4'
            aria-busy='true'
            aria-label={t('dashboard.loading')}
          >
            <Skeleton className='h-28 w-full' />
            <Skeleton className='h-64 w-full' />
          </div>
        ) : board.isError ? (
          <p role='alert' className='text-sm text-destructive'>
            {t('dashboard.failed')}
          </p>
        ) : widgets.length === 0 && granted.includes('portal.view') ? (
          // Families have no school numbers: their home is their children's page.
          <Navigate to='/portal' replace />
        ) : widgets.length === 0 && granted.includes('portal.self') ? (
          <Navigate to='/portal/me' replace />
        ) : widgets.length === 0 ? (
          <p className='text-muted-foreground'>{t('home.statsSoon')}</p>
        ) : (
          <>
            <div className='grid grid-cols-1 gap-4'>
              {stats.map((w) => (
                <WidgetCard
                  key={w.key}
                  widget={w}
                  currency={board.data!.currency}
                />
              ))}
            </div>
            {charts.length > 0 && (
              <div className='grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]'>
                {charts.map((w) => (
                  <WidgetCard
                    key={w.key}
                    widget={w}
                    currency={board.data!.currency}
                  />
                ))}
              </div>
            )}
          </>
        )}
      </Main>
    </>
  )
}
