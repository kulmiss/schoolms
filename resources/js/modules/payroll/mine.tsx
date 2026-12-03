import { useQuery } from '@tanstack/react-query'
import { FileText } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { formatMoney } from '@/lib/money'
import { Button } from '@/components/ui/button'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { openPdf, payrollApi } from './api'

/** /payslips — my own approved payslips (D156). */
export function MyPayslipsPage() {
  const { t, i18n } = useTranslation()
  const data = useQuery({
    queryKey: ['payroll', 'mine'],
    queryFn: payrollApi.mine,
  }).data
  const list = data?.data

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('payroll.mine.title')}
          description={t('payroll.mine.description')}
        />
        {list?.length === 0 && (
          <p className='text-muted-foreground'>{t('payroll.mine.none')}</p>
        )}
        {list && list.length > 0 && (
          <ul className='grid gap-2' aria-label={t('payroll.mine.title')}>
            {list.map((s) => (
              <li
                key={s.id}
                className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2'
              >
                <span>
                  <span className='font-medium'>{s.month}</span>
                  <span className='block text-sm text-muted-foreground tabular-nums'>
                    {t('payroll.mine.net', {
                      net: formatMoney(
                        s.net,
                        data?.currency ?? 'USD',
                        i18n.language
                      ),
                    })}
                  </span>
                </span>
                <Button
                  size='sm'
                  variant='outline'
                  onClick={() =>
                    openPdf(payrollApi.pdfPath(s.id)).catch((err: unknown) =>
                      toast.error(
                        err instanceof ApiError ? err.message : t('app.error')
                      )
                    )
                  }
                >
                  <FileText aria-hidden /> {t('payroll.payslip')}
                </Button>
              </li>
            ))}
          </ul>
        )}
      </Main>
    </>
  )
}
