import { useNavigate, useRouter } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'

type ErrorKind = 401 | 403 | 404 | 500 | 503

/** One error screen for all codes (shadcn-admin error pages, translated). */
export function ErrorPage({
  code,
  minimal = false,
  className,
}: {
  code: ErrorKind
  minimal?: boolean
  className?: string
}) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { history } = useRouter()

  return (
    <div className={cn('h-svh w-full', className)}>
      <div className='m-auto flex h-full w-full flex-col items-center justify-center gap-2 px-4'>
        {!minimal && (
          <h1 className='text-[7rem] leading-tight font-bold'>{code}</h1>
        )}
        <span className='font-medium'>{t(`errors.${code}.title`)}</span>
        <p className='max-w-sm text-center text-muted-foreground'>
          {t(`errors.${code}.text`)}
        </p>
        {!minimal && code !== 503 && (
          <div className='mt-6 flex gap-4'>
            <Button variant='outline' onClick={() => history.go(-1)}>
              {t('errors.back')}
            </Button>
            <Button onClick={() => navigate({ to: '/' })}>
              {t('errors.home')}
            </Button>
          </div>
        )}
      </div>
    </div>
  )
}

export const NotFoundError = () => <ErrorPage code={404} />
export const GeneralError = () => <ErrorPage code={500} />
export const ForbiddenError = () => <ErrorPage code={403} />
