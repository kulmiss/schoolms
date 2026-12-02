import { useSearch } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { useCan } from '@/lib/session'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { AttendanceMarks } from './marks'
import { OutboxNotice } from './outbox-notice'
import { TakeAttendance } from './take'

export function AttendancePage() {
  const { t } = useTranslation()
  const canManage = useCan()('attendance.manage')
  const initial = useSearch({ from: '/_authenticated/attendance/' })

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('attendance.title')}
          description={t('attendance.description')}
        />
        <OutboxNotice />
        {canManage ? (
          <Tabs defaultValue='take' className='gap-4'>
            <TabsList>
              <TabsTrigger value='take'>
                {t('attendance.tabs.take')}
              </TabsTrigger>
              <TabsTrigger value='marks'>
                {t('attendance.tabs.marks')}
              </TabsTrigger>
            </TabsList>
            <TabsContent value='take'>
              <TakeAttendance initial={initial} />
            </TabsContent>
            <TabsContent value='marks'>
              <AttendanceMarks />
            </TabsContent>
          </Tabs>
        ) : (
          <TakeAttendance initial={initial} />
        )}
      </Main>
    </>
  )
}
