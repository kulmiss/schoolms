import { useTranslation } from 'react-i18next'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SetupTab } from './setup'
import { StudentsTab } from './students'

/** Fees: student accounts, and the fee setup (types and plans per class). */
export function FeesPage() {
  const { t } = useTranslation()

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
            <TabsTrigger value='setup'>{t('fees.tabs.setup')}</TabsTrigger>
          </TabsList>
          <TabsContent value='students'>
            <StudentsTab />
          </TabsContent>
          <TabsContent value='setup'>
            <SetupTab />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}
