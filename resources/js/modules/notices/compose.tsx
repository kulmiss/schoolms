import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { noticesApi, type ParentHit, type Target } from './api'

const MAX_FILE = 5 * 1024 * 1024

function Tick({
  label,
  checked,
  onChange,
  disabled,
}: {
  label: string
  checked: boolean
  onChange: (on: boolean) => void
  disabled?: boolean
}) {
  return (
    <label className='flex items-center gap-2 text-sm'>
      <Checkbox
        checked={checked}
        disabled={disabled}
        onCheckedChange={(c) => onChange(c === true)}
      />
      {label}
    </label>
  )
}

const toggle = (list: string[], id: string, on: boolean) =>
  on ? [...list, id] : list.filter((x) => x !== id)

/** Writing a notice: who gets it, the text and one optional private file (D126–D129). */
export function ComposeDialog({ onClose }: { onClose: () => void }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const options = useQuery({
    queryKey: ['notices', 'options'],
    queryFn: noticesApi.options,
  }).data
  const [title, setTitle] = useState('')
  const [body, setBody] = useState('')
  const [whole, setWhole] = useState(false)
  const [allStaff, setAllStaff] = useState(false)
  const [classes, setClasses] = useState<string[]>([])
  const [sections, setSections] = useState<string[]>([])
  const [groups, setGroups] = useState<string[]>([])
  const [parents, setParents] = useState<ParentHit[]>([])
  const [toParents, setToParents] = useState(true)
  const [toStudents, setToStudents] = useState(false)
  const [toStaff, setToStaff] = useState(false)
  const [file, setFile] = useState<File | null>(null)
  const [q, setQ] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const found = useQuery({
    queryKey: ['notices', 'parents', q.trim()],
    queryFn: () => noticesApi.parents(q.trim()),
    enabled: q.trim().length >= 2,
  }).data?.data

  const targets: Target[] = [
    ...(whole ? [{ kind: 'school' as const, id: null }] : []),
    ...(allStaff ? [{ kind: 'staff' as const, id: null }] : []),
    ...classes.map((id) => ({ kind: 'class' as const, id })),
    ...sections.map((id) => ({ kind: 'section' as const, id })),
    ...groups.map((id) => ({ kind: 'group' as const, id })),
    ...parents.map((p) => ({ kind: 'parent' as const, id: p.id })),
  ]

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (title.trim() === '' || body.trim() === '') {
      setError(t('notices.compose.needText'))
      return
    }
    if (targets.length === 0) {
      setError(t('notices.compose.needTarget'))
      return
    }
    if (file && file.size > MAX_FILE) {
      setError(t('notices.compose.fileTooBig'))
      return
    }
    setBusy(true)
    try {
      const sent = await noticesApi.send({
        title: title.trim(),
        body: body.trim(),
        to_parents: toParents,
        to_students: toStudents,
        to_staff: whole && toStaff,
        targets,
        file,
      })
      toast.success(t('notices.compose.sent', { count: sent.recipients }))
      void client.invalidateQueries({ queryKey: ['notices'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>{t('notices.new')}</DialogTitle>
        </DialogHeader>
        <form id='notice-form' className='grid gap-4' onSubmit={submit}>
          <div className='grid gap-1'>
            <Label htmlFor='notice-title'>{t('notices.compose.title')}</Label>
            <Input
              id='notice-title'
              value={title}
              maxLength={120}
              onChange={(e) => setTitle(e.target.value)}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='notice-body'>{t('notices.compose.body')}</Label>
            <Textarea
              id='notice-body'
              value={body}
              maxLength={5000}
              rows={6}
              onChange={(e) => setBody(e.target.value)}
            />
          </div>

          <fieldset className='grid gap-2'>
            <legend className='mb-1 text-sm font-medium'>
              {t('notices.compose.who')}
            </legend>
            {options?.all && (
              <div className='flex flex-wrap gap-4'>
                <Tick
                  label={t('notices.compose.whole')}
                  checked={whole}
                  onChange={setWhole}
                />
                <Tick
                  label={t('notices.compose.allStaff')}
                  checked={allStaff}
                  onChange={setAllStaff}
                />
              </div>
            )}
            {!options?.all && (
              <p className='text-xs text-muted-foreground'>
                {t('notices.compose.teacherHelp')}
              </p>
            )}
            <ul className='grid gap-2 sm:grid-cols-2'>
              {options?.classes.map((c) => (
                <li key={c.id} className='grid gap-1 rounded-md border p-2'>
                  {options.all ? (
                    <Tick
                      label={c.name}
                      checked={classes.includes(c.id)}
                      onChange={(on) => setClasses((l) => toggle(l, c.id, on))}
                    />
                  ) : (
                    <span className='text-sm font-medium'>{c.name}</span>
                  )}
                  <div className='flex flex-wrap gap-3 ps-6'>
                    {c.sections.map((s) => (
                      <Tick
                        key={s.id}
                        label={t('notices.compose.section', {
                          class: c.name,
                          section: s.name,
                        })}
                        checked={sections.includes(s.id)}
                        disabled={classes.includes(c.id)}
                        onChange={(on) =>
                          setSections((l) => toggle(l, s.id, on))
                        }
                      />
                    ))}
                  </div>
                </li>
              ))}
            </ul>
            {options && options.groups.length > 0 && (
              <div className='grid gap-1'>
                <span className='text-sm'>{t('notices.compose.groups')}</span>
                <div className='flex flex-wrap gap-3'>
                  {options.groups.map((g) => (
                    <Tick
                      key={g.id}
                      label={g.name}
                      checked={groups.includes(g.id)}
                      onChange={(on) => setGroups((l) => toggle(l, g.id, on))}
                    />
                  ))}
                </div>
              </div>
            )}
            <div className='grid gap-1'>
              <Label htmlFor='notice-parent'>
                {t('notices.compose.oneParent')}
              </Label>
              <Input
                id='notice-parent'
                value={q}
                placeholder={t('notices.compose.parentSearch')}
                onChange={(e) => setQ(e.target.value)}
              />
              {found && q.trim().length >= 2 && (
                <ul className='grid gap-1'>
                  {found.length === 0 && (
                    <li className='text-sm text-muted-foreground'>
                      {t('notices.compose.noParent')}
                    </li>
                  )}
                  {found.map((p) => (
                    <li key={p.id}>
                      <Button
                        type='button'
                        variant='ghost'
                        className='h-auto w-full justify-start py-1 text-start whitespace-normal'
                        disabled={parents.some((x) => x.id === p.id)}
                        onClick={() => {
                          setParents((l) => [...l, p])
                          setQ('')
                        }}
                      >
                        {t('notices.compose.parentOf', {
                          name: p.name,
                          children: p.children.join(', '),
                        })}
                      </Button>
                    </li>
                  ))}
                </ul>
              )}
              {parents.length > 0 && (
                <ul className='flex flex-wrap gap-2'>
                  {parents.map((p) => (
                    <li
                      key={p.id}
                      className='flex items-center gap-1 rounded-md border px-2 py-1 text-sm'
                    >
                      {p.name}
                      <Button
                        type='button'
                        variant='ghost'
                        size='icon'
                        className='size-6'
                        aria-label={t('notices.compose.removeParent', {
                          name: p.name,
                        })}
                        onClick={() =>
                          setParents((l) => l.filter((x) => x.id !== p.id))
                        }
                      >
                        <X aria-hidden />
                      </Button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </fieldset>

          <fieldset className='grid gap-2'>
            <legend className='mb-1 text-sm font-medium'>
              {t('notices.compose.reach')}
            </legend>
            <div className='flex flex-wrap gap-4'>
              <Tick
                label={t('notices.compose.parents')}
                checked={toParents}
                onChange={setToParents}
              />
              <Tick
                label={t('notices.compose.students')}
                checked={toStudents}
                onChange={setToStudents}
              />
              {options?.all && (
                <Tick
                  label={t('notices.compose.staffToo')}
                  checked={whole && toStaff}
                  disabled={!whole}
                  onChange={setToStaff}
                />
              )}
            </div>
          </fieldset>

          <div className='grid gap-1'>
            <Label htmlFor='notice-file'>{t('notices.compose.file')}</Label>
            <Input
              id='notice-file'
              type='file'
              accept='application/pdf,image/jpeg,image/png,image/webp'
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            />
            <p className='text-xs text-muted-foreground'>
              {t('notices.compose.fileHelp')}
            </p>
          </div>
          {error && (
            <p className='text-sm text-destructive' role='alert'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='notice-form' disabled={busy}>
            {t('notices.compose.send')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
