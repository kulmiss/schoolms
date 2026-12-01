import { useTranslation } from 'react-i18next'
import { useCan } from '@/lib/session'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { BellSchedules } from './bells'
import { SectionView } from './section-view'
import { Substitutions } from './substitutions'
import { TeacherView } from './teacher-view'

export function TimetablePage() {
  const { t } = useTranslation()
  const canManage = useCan()('timetable.manage')

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('timetable.title')}
          description={t('timetable.description')}
        />
        <Tabs defaultValue={canManage ? 'classes' : 'mine'} className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='classes'>
              {t('timetable.tabs.classes')}
            </TabsTrigger>
            <TabsTrigger value='mine'>
              {canManage
                ? t('timetable.tabs.teachers')
                : t('timetable.tabs.mine')}
            </TabsTrigger>
            <TabsTrigger value='subs'>
              {t('timetable.tabs.substitutions')}
            </TabsTrigger>
            <TabsTrigger value='bells'>{t('timetable.tabs.bells')}</TabsTrigger>
          </TabsList>
          <TabsContent value='classes'>
            <SectionView canManage={canManage} />
          </TabsContent>
          <TabsContent value='mine'>
            <TeacherView canChoose={canManage} />
          </TabsContent>
          <TabsContent value='subs'>
            <Substitutions canManage={canManage} />
          </TabsContent>
          <TabsContent value='bells'>
            <BellSchedules canManage={canManage} />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}
