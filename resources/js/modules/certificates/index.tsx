import { useTranslation } from 'react-i18next'
import { useCan } from '@/lib/session'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { GiveTab } from './give'
import { GivenTab } from './given'
import { TemplatesTab } from './templates'

/** Certificates and letters: give them, see what was given, change the templates. */
export function CertificatesPage() {
  const { t } = useTranslation()
  const can = useCan()
  const issue = can('certificates.issue')

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('certificates.title')}
          description={t('certificates.description')}
        />
        <Tabs defaultValue={issue ? 'give' : 'given'} className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            {issue && (
              <TabsTrigger value='give'>
                {t('certificates.tabs.give')}
              </TabsTrigger>
            )}
            <TabsTrigger value='given'>
              {t('certificates.tabs.given')}
            </TabsTrigger>
            <TabsTrigger value='templates'>
              {t('certificates.tabs.templates')}
            </TabsTrigger>
          </TabsList>
          {issue && (
            <TabsContent value='give'>
              <GiveTab />
            </TabsContent>
          )}
          <TabsContent value='given'>
            <GivenTab />
          </TabsContent>
          <TabsContent value='templates'>
            <TemplatesTab />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}
