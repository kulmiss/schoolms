import { useQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { get, NetworkError } from '@/lib/api'
import { withDeviceCopy } from '@/lib/offline-copy'
import { canDo, moduleOn, personalKey, useMe } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { type Kind } from './api'
import { OutboxNotice } from './outbox-notice'
import { MyCheckIn } from './staff'

interface Taken {
  done: boolean
  counts: Record<Kind, number> | null
}

interface Today {
  date: string
  mode: 'daily' | 'period'
  closed: 'weekend' | 'holiday' | 'no_year' | null
  holiday: string | null
  classes: { section: { id: string; label: string }; taken: Taken }[]
  lessons: {
    id: string
    starts_at: string | null
    ends_at: string | null
    period: string | null
    subject: string | null
    section: { id: string; label: string }
    state: 'own' | 'covering' | 'covered' | 'cancelled'
    covered_by: string | null
    attendance: boolean
    taken: Taken | null
  }[]
}

/** A teacher's day: the lists to take and the lessons to teach. One tap to each list. */
export function TodayPage() {
  const { t } = useTranslation()
  const dates = useDates()
  const me = useMe()
  const diaryOn = moduleOn(me, 'diary') && canDo(me, 'diary.write')
  const marksOn = moduleOn(me, 'exams') && canDo(me, 'exams.enter')
  const scope = me ? personalKey(me, '') : ''
  const today = useQuery({
    // Reads the phone's copy when offline, so it must run without internet too.
    networkMode: 'always',
    queryKey: ['attendance', 'today', scope],
    queryFn: () =>
      withDeviceCopy(`${scope}attendance.today`, () =>
        get<Today>('/attendance/today')
      ),
    enabled: scope !== '',
  })
  const data = today.data

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('attendance.today.title')}
          description={data ? dates.day(data.date) : undefined}
        />
        <OutboxNotice />
        {moduleOn(me, 'attendance.staff') &&
          canDo(me, 'attendance.checkin') && <MyCheckIn />}
        {today.error instanceof NetworkError && (
          <Alert>
            <AlertDescription>
              {t('attendance.offline.noCopy')}
            </AlertDescription>
          </Alert>
        )}
        {data?.closed && (
          <Alert>
            <AlertDescription>
              {t(`attendance.today.closed.${data.closed}`, {
                name: data.holiday ?? '',
              })}
            </AlertDescription>
          </Alert>
        )}
        {data &&
          !data.closed &&
          data.classes.length === 0 &&
          data.lessons.length === 0 && (
            <p className='text-muted-foreground'>
              {t('attendance.today.nothing')}
            </p>
          )}
        {data && data.classes.length > 0 && (
          <Card>
            <CardHeader>
              <CardTitle>
                <h2>{t('attendance.today.attendanceTitle')}</h2>
              </CardTitle>
            </CardHeader>
            <CardContent>
              <ul className='divide-y'>
                {data.classes.map((c) => (
                  <li
                    key={c.section.id}
                    className='flex flex-wrap items-center justify-between gap-2 py-3'
                  >
                    <div className='grid gap-1'>
                      <span className='font-medium'>{c.section.label}</span>
                      <TakenLine taken={c.taken} />
                    </div>
                    <TakeButton
                      taken={c.taken}
                      section={c.section.id}
                      date={data.date}
                    />
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        )}
        {data && data.lessons.length > 0 && (
          <Card>
            <CardHeader>
              <CardTitle>
                <h2>{t('attendance.today.lessonsTitle')}</h2>
              </CardTitle>
            </CardHeader>
            <CardContent>
              <ol className='divide-y'>
                {data.lessons.map((l) => {
                  const away = l.state === 'covered' || l.state === 'cancelled'
                  return (
                    <li
                      key={l.id}
                      className={cn(
                        'flex flex-wrap items-center justify-between gap-2 py-3',
                        away && 'text-muted-foreground'
                      )}
                    >
                      <div className='grid gap-1'>
                        <span className='text-sm tabular-nums'>
                          {l.starts_at}–{l.ends_at}
                        </span>
                        <span
                          className={cn(
                            'font-medium',
                            l.state === 'cancelled' && 'line-through'
                          )}
                        >
                          {l.subject} · {l.section.label}
                        </span>
                        {l.state !== 'own' && (
                          <Badge
                            variant={
                              l.state === 'covering' ? 'default' : 'secondary'
                            }
                            className='w-fit'
                          >
                            {l.state === 'covered'
                              ? l.covered_by
                                ? t('attendance.today.state.covered', {
                                    name: l.covered_by,
                                  })
                                : t('attendance.today.state.coveredNobody')
                              : t(`attendance.today.state.${l.state}`)}
                          </Badge>
                        )}
                        {l.attendance && l.taken && (
                          <TakenLine taken={l.taken} />
                        )}
                      </div>
                      <div className='flex flex-wrap gap-2'>
                        {l.attendance && l.taken && (
                          <TakeButton
                            taken={l.taken}
                            section={l.section.id}
                            lesson={l.id}
                            date={data.date}
                          />
                        )}
                        {/* One tap to the diary and marks of this lesson (when those modules are on). */}
                        {!away && diaryOn && (
                          <Button asChild variant='outline'>
                            <Link
                              to='/diary'
                              search={{ lesson: l.id, date: data.date }}
                            >
                              {t('attendance.today.diary')}
                            </Link>
                          </Button>
                        )}
                        {!away && marksOn && (
                          <Button asChild variant='outline'>
                            <Link to='/exams'>
                              {t('attendance.today.marks')}
                            </Link>
                          </Button>
                        )}
                      </div>
                    </li>
                  )
                })}
              </ol>
            </CardContent>
          </Card>
        )}
      </Main>
    </>
  )
}

function TakenLine({ taken }: { taken: Taken }) {
  const { t } = useTranslation()
  return (
    <span className='flex flex-wrap items-center gap-2 text-sm'>
      <Badge variant={taken.done ? 'default' : 'outline'}>
        {taken.done ? t('attendance.today.done') : t('attendance.today.todo')}
      </Badge>
      {taken.counts && (
        <span className='text-muted-foreground'>
          {t('attendance.today.counts', taken.counts)}
        </span>
      )}
    </span>
  )
}

function TakeButton({
  taken,
  section,
  lesson,
  date,
}: {
  taken: Taken
  section: string
  lesson?: string
  date: string
}) {
  const { t } = useTranslation()
  return (
    <Button asChild variant={taken.done ? 'outline' : 'default'}>
      <Link to='/attendance' search={{ section, lesson, date }}>
        {taken.done ? t('attendance.today.change') : t('attendance.today.take')}
      </Link>
    </Button>
  )
}
