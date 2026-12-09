import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { certificatesApi, openPdf, type PickStudent } from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

export function GiveTab() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const templates = useQuery({
    queryKey: ['certificates', 'templates'],
    queryFn: certificatesApi.templates,
  })
  const [template, setTemplate] = useState('')
  const [section, setSection] = useState('')
  const [search, setSearch] = useState('')
  const [picked, setPicked] = useState<PickStudent[]>([])
  const [busy, setBusy] = useState(false)
  const q = search.trim()
  const by = q.length >= 2 ? { q } : section !== '' ? { section } : null
  const students = useQuery({
    queryKey: ['certificates', 'students', by],
    queryFn: () => certificatesApi.students(by!),
    enabled: by !== null,
  })

  const list = students.data?.data ?? []
  const pickedIds = picked.map((p) => p.id)
  const allPicked =
    list.length > 0 && list.every((s) => pickedIds.includes(s.id))

  function toggle(s: PickStudent, on: boolean) {
    setPicked((p) => (on ? [...p, s] : p.filter((x) => x.id !== s.id)))
  }

  async function preview() {
    try {
      await openPdf(certificatesApi.previewPath(template, picked[0]!.id))
    } catch (e) {
      failed(e, t('app.error'))
    }
  }

  async function give() {
    setBusy(true)
    try {
      const { data } = await certificatesApi.issue(template, pickedIds)
      toast.success(
        t('certificates.given', {
          count: data.length,
          first: data[0]?.number,
          last: data[data.length - 1]?.number,
        })
      )
      setPicked([])
      await client.invalidateQueries({ queryKey: ['certificates', 'list'] })
      await openPdf(certificatesApi.pdfPath(data.map((i) => i.id)))
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const all = templates.data
  if (!all) return null
  const kinds = (['certificate', 'letter'] as const).filter((k) =>
    all.data.some((x) => x.kind === k)
  )

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='give-template'>{t('certificates.template')}</Label>
          <Select value={template} onValueChange={setTemplate}>
            <SelectTrigger id='give-template' className='w-64'>
              <SelectValue placeholder={t('certificates.chooseTemplate')} />
            </SelectTrigger>
            <SelectContent>
              {kinds.map((k) => (
                <SelectGroup key={k}>
                  <SelectLabel>{t(`certificates.kind.${k}`)}</SelectLabel>
                  {all.data
                    .filter((x) => x.kind === k)
                    .map((x) => (
                      <SelectItem key={x.id} value={x.id}>
                        {x.name}
                      </SelectItem>
                    ))}
                </SelectGroup>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='give-section'>{t('certificates.section')}</Label>
          <Select
            value={section}
            onValueChange={(v) => {
              setSection(v)
              setSearch('')
            }}
          >
            <SelectTrigger id='give-section' className='w-44'>
              <SelectValue placeholder='—' />
            </SelectTrigger>
            <SelectContent>
              {all.sections.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='give-search'>{t('certificates.orSearch')}</Label>
          <Input
            id='give-search'
            className='w-64'
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
      </div>
      {q.length === 1 && (
        <p className='text-sm text-muted-foreground'>
          {t('certificates.searchHint')}
        </p>
      )}
      {by !== null && students.data && (
        <div className='grid gap-2 rounded-md border p-3'>
          {list.length === 0 ? (
            <p className='text-sm text-muted-foreground'>
              {t('certificates.noStudents')}
            </p>
          ) : (
            <>
              <label className='flex items-center gap-2 text-sm font-medium'>
                <Checkbox
                  checked={allPicked}
                  onCheckedChange={(c) =>
                    setPicked((p) =>
                      c === true
                        ? [
                            ...p,
                            ...list.filter((s) => !pickedIds.includes(s.id)),
                          ]
                        : p.filter((x) => !list.some((s) => s.id === x.id))
                    )
                  }
                />
                {t('certificates.pickAll')}
              </label>
              <ul className='grid gap-1 sm:grid-cols-2 lg:grid-cols-3'>
                {list.map((s) => (
                  <li key={s.id}>
                    <label className='flex items-center gap-2 text-sm'>
                      <Checkbox
                        checked={pickedIds.includes(s.id)}
                        onCheckedChange={(c) => toggle(s, c === true)}
                      />
                      <span>{s.name}</span>
                      <span className='text-xs text-muted-foreground'>
                        {s.number}
                      </span>
                      {s.status !== 'active' && (
                        <Badge variant='outline'>
                          {t('certificates.former')}
                        </Badge>
                      )}
                    </label>
                  </li>
                ))}
              </ul>
            </>
          )}
        </div>
      )}
      <div className='flex flex-wrap items-center gap-2'>
        <span className='text-sm'>
          {t('certificates.picked', { count: picked.length })}
        </span>
        <Button
          variant='outline'
          disabled={template === '' || picked.length === 0}
          title={t('certificates.previewHelp')}
          onClick={() => void preview()}
        >
          {t('certificates.preview')}
        </Button>
        <Button
          disabled={busy || template === '' || picked.length === 0}
          onClick={() => void give()}
        >
          {t('certificates.give', { count: picked.length })}
        </Button>
      </div>
    </div>
  )
}
