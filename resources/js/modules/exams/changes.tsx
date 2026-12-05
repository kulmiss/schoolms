import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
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
  type ChangeRequest,
  examsApi,
  fieldErrors,
  type MarkSheet,
} from './api'
import { readCell, readWord } from './cells'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

type Filter = 'all' | ChangeRequest['status']

/** Changes to published marks: the principal decides; others follow their own. */
export function ChangesTab() {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const decide = useCan()('exams.publish')
  const [filter, setFilter] = useState<Filter>('pending')
  const [notes, setNotes] = useState<Record<string, string>>({})
  const changes = useQuery({
    queryKey: ['exams', 'changes', filter],
    queryFn: () => examsApi.changes(filter === 'all' ? undefined : filter),
  })

  return (
    <div className='grid gap-4'>
      <p className='text-sm text-muted-foreground'>{t('exams.changes.help')}</p>
      <div className='grid w-44 gap-1'>
        <Label htmlFor='changes-filter'>{t('exams.changes.show')}</Label>
        <Select value={filter} onValueChange={(v) => setFilter(v as Filter)}>
          <SelectTrigger id='changes-filter'>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {(['pending', 'approved', 'refused', 'all'] as const).map((f) => (
              <SelectItem key={f} value={f}>
                {t(`exams.changes.filter.${f}`)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {changes.data && changes.data.data.length === 0 && (
        <p className='text-muted-foreground'>{t('exams.changes.none')}</p>
      )}
      <ul className='grid gap-3'>
        {changes.data?.data.map((c) => (
          <li key={c.id} className='grid gap-2 rounded-md border p-3'>
            <div className='flex flex-wrap items-center gap-2'>
              <span className='font-medium'>{c.student}</span>
              <Badge variant='outline'>
                {t(`exams.changes.filter.${c.status}`)}
              </Badge>
              {c.is_big && (
                <Badge variant='destructive'>{t('exams.changes.big')}</Badge>
              )}
            </div>
            <p className='text-sm text-muted-foreground'>
              {c.exam} · {c.subject} · {c.section}
            </p>
            <p className='text-sm'>
              {t('exams.changes.from', { old: c.old, new: c.new })}
              {c.max_marks !== null &&
                ` (${t('exams.outOf', { max: c.max_marks })})`}
            </p>
            <p className='text-sm'>
              {t('exams.changes.reason')}: {c.reason}
            </p>
            <p className='text-xs text-muted-foreground'>
              {t('exams.changes.asked', {
                name: c.requested_by ?? '–',
                time: dates.dateTime(c.asked_at),
              })}
              {c.decided_at &&
                ` · ${t('exams.changes.decided', {
                  name: c.decided_by ?? '–',
                  time: dates.dateTime(c.decided_at),
                })}`}
              {c.note && ` · ${c.note}`}
            </p>
            {decide && c.status === 'pending' && (
              <div className='flex flex-wrap items-end gap-2'>
                <Input
                  aria-label={t('exams.changes.note')}
                  placeholder={t('exams.changes.note')}
                  className='max-w-sm'
                  maxLength={300}
                  value={notes[c.id] ?? ''}
                  onChange={(e) =>
                    setNotes((n) => ({ ...n, [c.id]: e.target.value }))
                  }
                />
                {([true, false] as const).map((approve) => (
                  <Button
                    key={String(approve)}
                    size='sm'
                    variant={approve ? 'default' : 'outline'}
                    onClick={() =>
                      void examsApi
                        .decideChange(c.id, approve, notes[c.id] ?? '')
                        .then(() => {
                          toast.success(
                            approve
                              ? t('exams.changes.approved')
                              : t('exams.changes.refused')
                          )
                          return client.invalidateQueries({
                            queryKey: ['exams'],
                          })
                        })
                        .catch((e: unknown) => failed(e, t('app.error')))
                    }
                  >
                    {approve
                      ? t('exams.changes.approve')
                      : t('exams.changes.refuse')}
                  </Button>
                ))}
              </div>
            )}
          </li>
        ))}
      </ul>
    </div>
  )
}

/** Asking for a change to one published mark, with a reason. */
export function AskChangeDialog({
  sheet,
  student,
  onClose,
}: {
  sheet: MarkSheet
  student: MarkSheet['students'][number]
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const words = sheet.scale.kind === 'words'
  const [value, setValue] = useState('')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const read = words
    ? readWord(value)
    : (() => {
        const r = readCell(value, sheet.max_marks)
        return r === null ? null : { ...r, word: null }
      })()

  async function send(e: React.FormEvent) {
    e.preventDefault()
    if (read === null) return
    setErrors({})
    try {
      await examsApi.askChange(
        { sheet: sheet.sheet, section: sheet.section.id },
        { student: student.id, reason, ...read }
      )
      toast.success(t('exams.changes.sent'))
      await client.invalidateQueries({ queryKey: ['exams', 'changes'] })
      onClose()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0)
        setErrors(fieldErrors(err.errors))
      else failed(err, t('app.error'))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {t('exams.changes.askTitle', { name: student.name })}
          </DialogTitle>
          <DialogDescription>{t('exams.changes.askHelp')}</DialogDescription>
        </DialogHeader>
        <form id='ask-change' className='grid gap-3' onSubmit={send}>
          <div className='grid gap-1'>
            <Label htmlFor='change-mark'>{t('exams.changes.newMark')}</Label>
            {words ? (
              <select
                id='change-mark'
                className='h-9 rounded-md border bg-background px-2 text-sm'
                value={value}
                onChange={(e) => setValue(e.target.value)}
              >
                <option value=''>—</option>
                {sheet.scale.bands.map((b) => (
                  <option key={b.label} value={`word:${b.label}`}>
                    {b.label}
                  </option>
                ))}
                <option value='state:absent'>{t('exams.marks.absent')}</option>
                <option value='state:excused'>
                  {t('exams.marks.excused')}
                </option>
              </select>
            ) : (
              <Input
                id='change-mark'
                inputMode='decimal'
                aria-invalid={read === null}
                value={value}
                onChange={(e) => setValue(e.target.value)}
              />
            )}
            {!words && (
              <p className='text-xs text-muted-foreground'>
                {t('exams.changes.markHelp', { max: sheet.max_marks })}
              </p>
            )}
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='change-reason'>{t('exams.changes.reason')}</Label>
            <Textarea
              id='change-reason'
              maxLength={300}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
          {Object.values(errors).map((m) => (
            <p key={m} className='text-sm text-destructive' role='alert'>
              {m}
            </p>
          ))}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button
            type='submit'
            form='ask-change'
            disabled={value === '' || read === null || reason.trim().length < 5}
          >
            {t('exams.changes.send')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
