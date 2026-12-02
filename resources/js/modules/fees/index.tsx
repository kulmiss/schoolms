import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useSchoolFormat } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { feesApi } from './api'
import { WaitingTab } from './credit'
import { SetupTab } from './setup'
import { StudentsTab } from './students'

/** Fees: student accounts, money waiting for a decision, and the fee setup (types and plans per class). */
export function FeesPage() {
  const { t } = useTranslation()
  const { currency } = useSchoolFormat()
  const waiting = useQuery({
    queryKey: ['fees', 'waiting'],
    queryFn: feesApi.waiting,
  }).data
  const count = waiting ? waiting.advances.length + waiting.refunds.length : 0

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('fees.title')}
          description={t('fees.description')}
        />
        <Tabs defaultValue='students' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='students'>
              {t('fees.tabs.students')}
            </TabsTrigger>
            <TabsTrigger value='waiting'>
              {t('fees.tabs.waiting')}
              {count > 0 && (
                <Badge variant='secondary' className='ms-1'>
                  {count}
                </Badge>
              )}
            </TabsTrigger>
            <TabsTrigger value='setup'>{t('fees.tabs.setup')}</TabsTrigger>
          </TabsList>
          <TabsContent value='students'>
            <StudentsTab />
          </TabsContent>
          <TabsContent value='waiting'>
            <WaitingTab currency={currency} />
          </TabsContent>
          <TabsContent value='setup'>
            <SetupTab />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}
