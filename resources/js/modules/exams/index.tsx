import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { examsApi } from './api'
import { ExamsList } from './exams-list'
import { Grading } from './grading'
import { ExamSetup } from './setup'

/** Exams: the exams of each term, grading scales, and setup (D79–D82). */
export function ExamsPage() {
  const { t } = useTranslation()
  const setup = useQuery({
    queryKey: ['exams', 'setup'],
    queryFn: examsApi.setup,
  })

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('exams.title')}
          description={t('exams.description')}
        />
        {setup.data && (
          <Tabs defaultValue='exams' className='gap-4'>
            <TabsList className='max-w-full justify-start overflow-x-auto'>
              <TabsTrigger value='exams'>{t('exams.tabs.exams')}</TabsTrigger>
              <TabsTrigger value='grading'>
                {t('exams.tabs.grading')}
              </TabsTrigger>
              <TabsTrigger value='setup'>{t('exams.tabs.setup')}</TabsTrigger>
            </TabsList>
            <TabsContent value='exams'>
              <ExamsList setup={setup.data} />
            </TabsContent>
            <TabsContent value='grading'>
              <Grading setup={setup.data} />
            </TabsContent>
            <TabsContent value='setup'>
              <ExamSetup setup={setup.data} />
            </TabsContent>
          </Tabs>
        )}
      </Main>
    </>
  )
}
