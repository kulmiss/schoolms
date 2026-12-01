import { useQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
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
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'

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
                <Link to='/settings'>{t('home.setupCta')}</Link>
              </Button>
            </CardContent>
          </Card>
        )}
        <p className='text-muted-foreground'>{t('home.statsSoon')}</p>
      </Main>
    </>
  )
}
