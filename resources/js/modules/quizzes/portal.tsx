import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from '@tanstack/react-router'
import { Page as PortalPage } from '@/modules/portal/pages'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { quizzesApi } from './api'

/** /portal/quizzes/:id — one child's quizzes: start or continue (the student), scores (both) (D143). */
export function QuizzesPortalPage() {
  const { id } = useParams({ from: '/_authenticated/portal/quizzes/$id' })
  const { t } = useTranslation()
  const dates = useDates()
  const navigate = useNavigate()
  const [busy, setBusy] = useState(false)
  const loaded = useQuery({
    queryKey: ['quizzes', 'portal', id],
    queryFn: () => quizzesApi.portal(id),
  }).data

  const start = async (quiz: string) => {
    setBusy(true)
    try {
      const attempt = await quizzesApi.start(quiz)
      await navigate({ to: '/quizzes/take/$id', params: { id: attempt.id } })
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <PortalPage title={t('quizzes.portal.page')}>
      {loaded?.data.length === 0 && (
        <p className='text-muted-foreground'>{t('quizzes.portal.empty')}</p>
      )}
      {loaded && loaded.data.length > 0 && (
        <ul className='grid gap-3' aria-label={t('quizzes.portal.page')}>
          {loaded.data.map((q) => (
            <li key={q.id} className='grid min-w-0 gap-2 rounded-lg border p-3'>
              <div className='flex flex-wrap items-start justify-between gap-2'>
                <div className='min-w-0'>
                  <p className='font-medium [overflow-wrap:anywhere]'>
                    {q.title}
                  </p>
                  {q.subject && (
                    <p className='text-sm text-muted-foreground'>{q.subject}</p>
                  )}
                </div>
                <Badge variant={q.state === 'open' ? 'default' : 'secondary'}>
                  {t(`quizzes.state.${q.state}`)}
                </Badge>
              </div>
              <p className='text-sm'>
                {q.state === 'upcoming'
                  ? t('quizzes.portal.opens', {
                      date: dates.dateTime(q.opens_at),
                    })
                  : t('quizzes.portal.closes', {
                      date: dates.dateTime(q.closes_at),
                    })}
              </p>
              <p className='text-xs text-muted-foreground'>
                {t('quizzes.facts', {
                  questions: q.questions,
                  tries: q.attempts,
                  time:
                    q.minutes === null
                      ? t('quizzes.noLimit')
                      : t('quizzes.minutes', { count: q.minutes }),
                })}
              </p>
              {q.tries.length > 0 && (
                <ul className='grid gap-1 text-sm'>
                  {q.tries.map((a, i) => (
                    <li key={a.id}>
                      <Link
                        to='/quizzes/take/$id'
                        params={{ id: a.id }}
                        className='underline-offset-4 hover:underline'
                      >
                        {t('quizzes.portal.tryScore', {
                          n: i + 1,
                          score: a.score,
                          total: a.total,
                        })}
                      </Link>
                    </li>
                  ))}
                </ul>
              )}
              {loaded.self && (q.running || q.can_start) && (
                <Button
                  className='w-fit'
                  disabled={busy}
                  onClick={() =>
                    q.running
                      ? void navigate({
                          to: '/quizzes/take/$id',
                          params: { id: q.running },
                        })
                      : void start(q.id)
                  }
                >
                  {q.running
                    ? t('quizzes.portal.continue')
                    : t('quizzes.portal.start')}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
    </PortalPage>
  )
}
