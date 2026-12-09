import { useSearch } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { moduleOn, useCan, useMe } from '@/lib/session'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { AttendanceCards } from './cards'
import { AttendanceMarks } from './marks'
import { OutboxNotice } from './outbox-notice'
import { AttendanceReports } from './reports'
import { StaffDay } from './staff'
import { TakeAttendance } from './take'

export function AttendancePage() {
  const { t } = useTranslation()
  const canManage = useCan()('attendance.manage')
  const me = useMe()
  const qr = canManage && moduleOn(me, 'attendance.qr')
  const staff = canManage && moduleOn(me, 'attendance.staff')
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
        <Tabs defaultValue='take' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='take'>{t('attendance.tabs.take')}</TabsTrigger>
            <TabsTrigger value='reports'>
              {t('attendance.tabs.reports')}
            </TabsTrigger>
            {canManage && (
              <TabsTrigger value='marks'>
                {t('attendance.tabs.marks')}
              </TabsTrigger>
            )}
            {qr && (
              <TabsTrigger value='cards'>
                {t('attendance.tabs.cards')}
              </TabsTrigger>
            )}
            {staff && (
              <TabsTrigger value='staff'>
                {t('attendance.tabs.staff')}
              </TabsTrigger>
            )}
          </TabsList>
          <TabsContent value='take'>
            <TakeAttendance initial={initial} />
          </TabsContent>
          <TabsContent value='reports'>
            <AttendanceReports />
          </TabsContent>
          {canManage && (
            <TabsContent value='marks'>
              <AttendanceMarks />
            </TabsContent>
          )}
          {qr && (
            <TabsContent value='cards'>
              <AttendanceCards />
            </TabsContent>
          )}
          {staff && (
            <TabsContent value='staff'>
              <StaffDay />
            </TabsContent>
          )}
        </Tabs>
      </Main>
    </>
  )
}
