import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, getBlob } from '@/lib/api'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import {
  type CardPeriod,
  examsApi,
  type ReportCardList,
  type Setup,
} from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Opens a PDF of the cards in a new tab (read with the session, never a public link). */
async function openPdf(path: string, fallback: string) {
  const tab = window.open('', '_blank')
  try {
    const blob = await getBlob(path)
    const url = URL.createObjectURL(blob)
    if (tab) tab.location.href = url
    else window.location.href = url
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (e) {
    tab?.close()
    failed(e, fallback)
  }
}

export function ReportCardsTab({ setup }: { setup: Setup }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const first = setup.years.find((y) => y.is_current) ?? setup.years[0]
  const [yearId, setYearId] = useState(first?.id ?? '')
  const year = setup.years.find((y) => y.id === yearId)
  const [section, setSection] = useState(setup.sections[0]?.id ?? '')
  const [period, setPeriod] = useState(first?.terms[0]?.id ?? 'year')
  const [busy, setBusy] = useState(false)
  const p: CardPeriod =
    period === 'year'
      ? { section, year: year?.id ?? '' }
      : { section, term: period }
  const list = useQuery({
    queryKey: ['exams', 'cards', section, period, p],
    queryFn: () => examsApi.reportCards(p),
    enabled: section !== '' && year !== undefined,
  })

  if (setup.sections.length === 0 || !year)
    return <p className='text-muted-foreground'>{t('exams.results.none')}</p>

  async function act(action: 'prepare' | 'approve' | 'reopen' | 'publish') {
    setBusy(true)
    try {
      const data = await examsApi.cardAction(action, p)
      client.setQueryData(['exams', 'cards', section, period, p], data)
      toast.success(t(`exams.cards.done.${action}`))
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const data = list.data
  const editable = data !== undefined && !data.archived

  return (
    <div className='grid gap-4'>
      <p className='text-sm text-muted-foreground'>{t('exams.cards.help')}</p>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='cards-year'>{t('exams.year')}</Label>
          <Select
            value={yearId}
            onValueChange={(v) => {
              setYearId(v)
              setPeriod(
                setup.years.find((y) => y.id === v)?.terms[0]?.id ?? 'year'
              )
            }}
          >
            <SelectTrigger id='cards-year' className='w-36'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {setup.years.map((y) => (
                <SelectItem key={y.id} value={y.id}>
                  {y.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='cards-section'>{t('exams.results.section')}</Label>
          <Select value={section} onValueChange={setSection}>
            <SelectTrigger id='cards-section' className='w-44'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {setup.sections.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='cards-period'>{t('exams.cards.period')}</Label>
          <Select value={period} onValueChange={setPeriod}>
            <SelectTrigger id='cards-period' className='w-44'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {year.terms.map((tm) => (
                <SelectItem key={tm.id} value={tm.id}>
                  {tm.name}
                </SelectItem>
              ))}
              <SelectItem value='year'>{t('exams.cards.wholeYear')}</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </div>

      {data && (
        <div className='flex flex-wrap items-center gap-2'>
          <span className='text-sm text-muted-foreground'>
            {t('exams.cards.counts', data.counts)}
          </span>
          {editable && data.may.comment && (
            <Button
              size='sm'
              variant='outline'
              disabled={busy}
              onClick={() => void act('prepare')}
            >
              {t('exams.cards.prepare')}
            </Button>
          )}
          {editable && data.may.decide && data.counts.draft > 0 && (
            <Button
              size='sm'
              disabled={busy}
              onClick={() => void act('approve')}
            >
              {t('exams.cards.approve')}
            </Button>
          )}
          {editable && data.may.decide && data.counts.approved > 0 && (
            <>
              <Button
                size='sm'
                variant='outline'
                disabled={busy}
                onClick={() => void act('reopen')}
              >
                {t('exams.cards.reopen')}
              </Button>
              {data.counts.draft === 0 && (
                <Button
                  size='sm'
                  disabled={busy}
                  onClick={() => void act('publish')}
                >
                  {t('exams.cards.publish')}
                </Button>
              )}
            </>
          )}
          {data.cards.length > 0 && (
            <Button
              size='sm'
              variant='outline'
              onClick={() =>
                void openPdf(examsApi.cardPdfPath(p), t('app.error'))
              }
            >
              {t('exams.cards.pdfAll')}
            </Button>
          )}
        </div>
      )}
      {data && data.cards.length === 0 && (
        <p className='text-muted-foreground'>{t('exams.cards.none')}</p>
      )}
      {data && data.counts.published > 0 && (
        <Alert>
          <AlertDescription>{t('exams.cards.publishedNote')}</AlertDescription>
        </Alert>
      )}
      <ul className='grid gap-3'>
        {data?.cards.map((c) => (
          <CardRow
            key={`${c.id}.${c.status}`}
            card={c}
            list={data}
            pdf={() =>
              void openPdf(examsApi.cardPdfPath(p, c.id), t('app.error'))
            }
          />
        ))}
      </ul>
    </div>
  )
}

function CardRow({
  card,
  list,
  pdf,
}: {
  card: ReportCardList['cards'][number]
  list: ReportCardList
  pdf: () => void
}) {
  const { t } = useTranslation()
  const [teacher, setTeacher] = useState(card.teacher_comment ?? '')
  const [principal, setPrincipal] = useState(card.principal_comment ?? '')
  const draft = card.status === 'draft' && !list.archived
  const save = (body: {
    teacher_comment?: string
    principal_comment?: string
  }) =>
    void examsApi
      .cardComment(card.id, body)
      .then(() => toast.success(t('exams.saved')))
      .catch((e: unknown) => failed(e, t('app.error')))

  return (
    <li className='grid gap-2 rounded-md border p-3'>
      <div className='flex flex-wrap items-center justify-between gap-2'>
        <div className='flex flex-wrap items-center gap-2'>
          <span className='font-medium'>{card.student.name}</span>
          <Badge variant={card.status === 'published' ? 'default' : 'outline'}>
            {t(`exams.cards.status.${card.status}`)}
          </Badge>
          {card.held && (
            <Badge variant='destructive'>{t('exams.cards.held')}</Badge>
          )}
          <span className='text-sm text-muted-foreground'>
            {card.average !== null && `${card.average}% · ${card.grade ?? ''}`}
            {card.rank !== null &&
              ` · ${t('exams.results.rankOf', { rank: card.rank, of: list.cards.filter((c) => c.rank !== null).length })}`}
          </span>
        </div>
        <Button size='sm' variant='outline' onClick={pdf}>
          {t('exams.cards.pdf')}
        </Button>
      </div>
      <div className='grid gap-1'>
        <Label htmlFor={`teacher-${card.id}`}>
          {t('exams.cards.teacherComment')}
        </Label>
        <Textarea
          id={`teacher-${card.id}`}
          maxLength={600}
          rows={2}
          disabled={!draft || !list.may.comment}
          value={teacher}
          onChange={(e) => setTeacher(e.target.value)}
          onBlur={() => {
            if (teacher !== (card.teacher_comment ?? ''))
              save({ teacher_comment: teacher })
          }}
        />
      </div>
      {(list.may.decide || card.principal_comment) && (
        <div className='grid gap-1'>
          <Label htmlFor={`principal-${card.id}`}>
            {t('exams.cards.principalComment')}
          </Label>
          <Textarea
            id={`principal-${card.id}`}
            maxLength={600}
            rows={2}
            disabled={!draft || !list.may.decide}
            value={principal}
            onChange={(e) => setPrincipal(e.target.value)}
            onBlur={() => {
              if (principal !== (card.principal_comment ?? ''))
                save({ principal_comment: principal })
            }}
          />
        </div>
      )}
    </li>
  )
}
