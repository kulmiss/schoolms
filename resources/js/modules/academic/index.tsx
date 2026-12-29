import { useTranslation } from 'react-i18next'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { Classes } from './classes'
import { Subjects } from './subjects'
import { Years } from './years'

export function AcademicPage() {
  const { t } = useTranslation()
  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('academic.title')}
          description={t('academic.description')}
        />
        <Tabs defaultValue='years' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='years'>{t('academic.tabs.years')}</TabsTrigger>
            <TabsTrigger value='classes'>
              {t('academic.tabs.classes')}
            </TabsTrigger>
            <TabsTrigger value='subjects'>
              {t('academic.tabs.subjects')}
            </TabsTrigger>
          </TabsList>
          <TabsContent value='years'>
            <Years />
          </TabsContent>
          <TabsContent value='classes'>
            <Classes />
          </TabsContent>
          <TabsContent value='subjects'>
            <Subjects />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}
