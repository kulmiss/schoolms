import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { get } from '@/lib/api'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { type Widget, WidgetCard } from '@/features/dashboard/widgets'
import { AdminPage } from './admin-page'
import { type Overview, type SchoolStatus } from './types'

export function AdminOverview() {
  const { t } = useTranslation()
  const overview = useQuery({
    queryKey: ['platform', 'overview'],
    queryFn: () => get<Overview>('/platform/overview'),
  })
  const data = overview.data
  const charts = useQuery({
    queryKey: ['platform', 'overview-charts'],
    queryFn: () =>
      get<{ currency: string; widgets: Widget[] }>('/platform/overview/charts'),
  })

  const tiles = [
    { label: t('admin.overview.schools'), value: data?.schools },
    { label: t('admin.overview.new'), value: data?.new_schools_30_days },
    { label: t('admin.overview.people'), value: data?.active_people },
    { label: t('admin.overview.demo'), value: data?.demo_schools },
  ]

  return (
    <AdminPage
      title={t('admin.overview.title')}
      description={t('admin.overview.description')}
    >
      <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-4'>
        {tiles.map((tile) => (
          <Card key={tile.label}>
            <CardHeader className='pb-2'>
              <CardTitle className='text-sm font-medium text-muted-foreground'>
                {tile.label}
              </CardTitle>
            </CardHeader>
            <CardContent className='text-3xl font-semibold tabular-nums'>
              {tile.value ?? '…'}
            </CardContent>
          </Card>
        ))}
      </div>
      <div className='grid gap-4 md:grid-cols-2'>
        <Card>
          <CardHeader>
            <CardTitle>{t('admin.overview.byStatus')}</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className='space-y-2 text-sm'>
              {data &&
                (Object.keys(data.by_status) as SchoolStatus[]).map((s) => (
                  <div key={s} className='flex justify-between'>
                    <dt>{t(`admin.status.${s}`)}</dt>
                    <dd className='font-medium tabular-nums'>
                      {data.by_status[s]}
                    </dd>
                  </div>
                ))}
            </dl>
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>{t('admin.overview.byPlan')}</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className='space-y-2 text-sm'>
              {data?.by_plan.map((p) => (
                <div key={p.key} className='flex justify-between'>
                  <dt>{p.name}</dt>
                  <dd className='font-medium tabular-nums'>{p.schools}</dd>
                </div>
              ))}
            </dl>
          </CardContent>
        </Card>
      </div>
      {charts.data && (
        <div className='grid grid-cols-1 gap-4 lg:grid-cols-2'>
          {charts.data.widgets.map((w) => (
            <div key={w.key} className='min-w-0'>
              <WidgetCard widget={w} currency={charts.data.currency} />
            </div>
          ))}
        </div>
      )}
    </AdminPage>
  )
}
