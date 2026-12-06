import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { NetworkError } from '@/lib/api'
import { withDeviceCopy } from '@/lib/offline-copy'
import { personalKey, useCan, useMe } from '@/lib/session'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { examsApi } from './api'
import { ChangesTab } from './changes'
import { ExamsList } from './exams-list'
import { Grading } from './grading'
import { MarksTab } from './marks'
import { PromotionTab } from './promotion'
import { ReportCardsTab } from './report-cards'
import { ResultsTab } from './results'
import { ExamSetup } from './setup'

/** Exams: entering marks, results, the exams of each term, grading and setup (D79–D82). */
export function ExamsPage() {
  const { t } = useTranslation()
  const can = useCan()
  const me = useMe()
  const scope = me ? personalKey(me, '') : ''
  const enter = can('exams.enter')
  const manage = can('exams.manage')
  const setup = useQuery({
    queryKey: ['exams', 'setup', scope],
    queryFn: () => withDeviceCopy(`${scope}exams.setup`, examsApi.setup),
    enabled: scope !== '',
    networkMode: 'always',
  })

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('exams.title')}
          description={t('exams.description')}
        />
        {setup.error instanceof NetworkError && (
          <Alert>
            <AlertDescription>{t('exams.marks.noCopy')}</AlertDescription>
          </Alert>
        )}
        {setup.data && (
          <Tabs
            defaultValue={enter && !manage ? 'marks' : 'exams'}
            className='gap-4'
          >
            <TabsList className='max-w-full justify-start overflow-x-auto'>
              {enter && (
                <TabsTrigger value='marks'>{t('exams.tabs.marks')}</TabsTrigger>
              )}
              {(enter || can('exams.publish')) && (
                <TabsTrigger value='changes'>
                  {t('exams.tabs.changes')}
                </TabsTrigger>
              )}
              <TabsTrigger value='cards'>{t('exams.tabs.cards')}</TabsTrigger>
              <TabsTrigger value='results'>
                {t('exams.tabs.results')}
              </TabsTrigger>
              <TabsTrigger value='exams'>{t('exams.tabs.exams')}</TabsTrigger>
              <TabsTrigger value='grading'>
                {t('exams.tabs.grading')}
              </TabsTrigger>
              {can('exams.promote') && (
                <TabsTrigger value='promotion'>
                  {t('exams.tabs.promotion')}
                </TabsTrigger>
              )}
              <TabsTrigger value='setup'>{t('exams.tabs.setup')}</TabsTrigger>
            </TabsList>
            {enter && (
              <TabsContent value='marks'>
                <MarksTab setup={setup.data} />
              </TabsContent>
            )}
            {(enter || can('exams.publish')) && (
              <TabsContent value='changes'>
                <ChangesTab />
              </TabsContent>
            )}
            <TabsContent value='cards'>
              <ReportCardsTab setup={setup.data} />
            </TabsContent>
            <TabsContent value='results'>
              <ResultsTab setup={setup.data} />
            </TabsContent>
            <TabsContent value='exams'>
              <ExamsList setup={setup.data} />
            </TabsContent>
            <TabsContent value='grading'>
              <Grading setup={setup.data} />
            </TabsContent>
            {can('exams.promote') && (
              <TabsContent value='promotion'>
                <PromotionTab setup={setup.data} />
              </TabsContent>
            )}
            <TabsContent value='setup'>
              <ExamSetup setup={setup.data} />
            </TabsContent>
          </Tabs>
        )}
      </Main>
    </>
  )
}
