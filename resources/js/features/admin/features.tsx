import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, put } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { AdminPage } from './admin-page'
import { SwitchSelect } from './switch-select'
import { type Switch } from './types'

interface Item {
  key: string
  module: string
  is_feature: boolean
  core: boolean
  default_plans: string[]
  global: Switch
  plans: Record<string, Switch>
}

interface Data {
  plans: { key: string; name: string }[]
  items: Item[]
}

export function AdminFeatures() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const features = useQuery({
    queryKey: ['platform', 'features'],
    queryFn: () => get<Data>('/platform/features'),
  })

  async function change(body: Record<string, unknown>) {
    try {
      await put('/platform/features', body)
      toast.success(t('app.saved'))
      await client.invalidateQueries({ queryKey: ['platform'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  const data = features.data

  return (
    <AdminPage
      title={t('admin.features.title')}
      description={t('admin.features.description')}
    >
      {data && data.items.length === 0 && (
        <p className='text-sm text-muted-foreground'>
          {t('admin.features.none')}
        </p>
      )}
      {data && data.items.length > 0 && (
        <div className='rounded-md border'>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t('admin.features.item')}</TableHead>
                <TableHead>{t('admin.features.all')}</TableHead>
                {data.plans.map((p) => (
                  <TableHead key={p.key}>{p.name}</TableHead>
                ))}
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.items.map((item) => (
                <TableRow key={item.key}>
                  <TableCell>
                    <p className={item.is_feature ? 'ps-4' : 'font-medium'}>
                      {item.is_feature ? item.key : item.module}
                    </p>
                  </TableCell>
                  {item.core ? (
                    <TableCell colSpan={data.plans.length + 1}>
                      <Badge variant='secondary'>
                        {t('admin.features.alwaysOn')}
                      </Badge>
                    </TableCell>
                  ) : (
                    <>
                      <TableCell>
                        <SwitchSelect
                          value={item.global}
                          defaultOn
                          label={`${item.key} · ${t('admin.features.all')}`}
                          onChange={(enabled) =>
                            void change({
                              scope: 'global',
                              key: item.key,
                              enabled,
                            })
                          }
                        />
                      </TableCell>
                      {data.plans.map((p) => (
                        <TableCell key={p.key}>
                          <SwitchSelect
                            value={item.plans[p.key] ?? null}
                            defaultOn={item.default_plans.includes(p.key)}
                            label={`${item.key} · ${p.name}`}
                            onChange={(enabled) =>
                              void change({
                                scope: 'plan',
                                plan: p.key,
                                key: item.key,
                                enabled,
                              })
                            }
                          />
                        </TableCell>
                      ))}
                    </>
                  )}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </AdminPage>
  )
}
