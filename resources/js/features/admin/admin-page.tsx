import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'

/** Page frame for Super Admin pages: shadcn-admin header + main area. */
export function AdminPage({
  title,
  description,
  actions,
  children,
}: {
  title?: string
  description?: string
  actions?: React.ReactNode
  children: React.ReactNode
}) {
  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        {title && (
          <PageTitle
            title={title}
            description={description ?? ''}
            actions={actions}
          />
        )}
        {children}
      </Main>
    </>
  )
}
