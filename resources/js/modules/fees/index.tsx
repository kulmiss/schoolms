import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useCan, useSchoolFormat } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { feesApi } from './api'
import { CashTab } from './closing'
import { WaitingTab } from './credit'
import { DebtorsTab, RemindersTab } from './reports'
import { SetupTab } from './setup'
import { StudentsTab } from './students'

/** Fees: student accounts, money waiting for a decision, debtors, reminders, cashier closing, and the fee setup. */
export function FeesPage() {
  const { t } = useTranslation()
  const { currency } = useSchoolFormat()
  const can = useCan()
  const cash = can('fees.collect') || can('fees.reopen_day')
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
            <TabsTrigger value='debtors'>{t('fees.tabs.reports')}</TabsTrigger>
            <TabsTrigger value='reminders'>
              {t('fees.tabs.reminders')}
            </TabsTrigger>
            {cash && (
              <TabsTrigger value='cash'>{t('fees.tabs.cash')}</TabsTrigger>
            )}
            <TabsTrigger value='setup'>{t('fees.tabs.setup')}</TabsTrigger>
          </TabsList>
          <TabsContent value='students'>
            <StudentsTab />
          </TabsContent>
          <TabsContent value='waiting'>
            <WaitingTab currency={currency} />
          </TabsContent>
          <TabsContent value='debtors'>
            <DebtorsTab currency={currency} />
          </TabsContent>
          <TabsContent value='reminders'>
            <RemindersTab currency={currency} />
          </TabsContent>
          {cash && (
            <TabsContent value='cash'>
              <CashTab currency={currency} />
            </TabsContent>
          )}
          <TabsContent value='setup'>
            <SetupTab />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}
