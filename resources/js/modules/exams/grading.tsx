import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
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
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import {
  type Band,
  examsApi,
  fieldErrors,
  type Scale,
  type ScaleKind,
  type Setup,
} from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

export function Grading({ setup }: { setup: Setup }) {
  const { t } = useTranslation()
  const manage = useCan()('exams.manage')
  const client = useQueryClient()
  const [editing, setEditing] = useState<Scale | 'new' | null>(null)
  const refresh = () => client.invalidateQueries({ queryKey: ['exams'] })

  return (
    <div className='grid grid-cols-1 gap-4'>
      <p className='text-sm text-muted-foreground'>{t('exams.grading.help')}</p>
      {manage && (
        <div>
          <Button onClick={() => setEditing('new')}>
            {t('exams.grading.add')}
          </Button>
        </div>
      )}
      <div className='grid grid-cols-1 gap-4 lg:grid-cols-2'>
        {setup.scales.map((scale) => (
          <Card key={scale.id}>
            <CardHeader className='flex flex-row flex-wrap items-center justify-between gap-2'>
              <CardTitle>
                <h2>
                  {scale.name}{' '}
                  <Badge variant='outline'>
                    {t(`exams.grading.kinds.${scale.kind}`)}
                  </Badge>
                </h2>
              </CardTitle>
              {manage && (
                <div className='flex gap-1'>
                  <Button
                    variant='outline'
                    size='sm'
                    onClick={() => setEditing(scale)}
                  >
                    {t('app.edit')}
                  </Button>
                  {!scale.built_in && (
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('exams.grading.delete', {
                        name: scale.name,
                      })}
                      onClick={() =>
                        void examsApi
                          .removeScale(scale.id)
                          .then(refresh)
                          .catch((e: unknown) => failed(e, t('app.error')))
                      }
                    >
                      <Trash2 />
                    </Button>
                  )}
                </div>
              )}
            </CardHeader>
            <CardContent>
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t('exams.grading.grade')}</TableHead>
                    {scale.kind === 'marks' && (
                      <TableHead>{t('exams.grading.from')}</TableHead>
                    )}
                    <TableHead>{t('exams.grading.remark')}</TableHead>
                    <TableHead>{t('exams.grading.pass')}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {scale.bands.map((b) => (
                    <TableRow key={b.label}>
                      <TableCell className='font-medium'>{b.label}</TableCell>
                      {scale.kind === 'marks' && (
                        <TableCell>{b.min_percent}%</TableCell>
                      )}
                      <TableCell>{b.remark}</TableCell>
                      <TableCell>
                        {b.is_pass
                          ? t('exams.grading.yes')
                          : t('exams.grading.no')}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </CardContent>
          </Card>
        ))}
      </div>

      <Card>
        <CardHeader>
          <CardTitle>
            <h2>{t('exams.grading.classesTitle')}</h2>
          </CardTitle>
        </CardHeader>
        <CardContent>
          <ul className='grid grid-cols-1 gap-2 sm:grid-cols-2'>
            {setup.classes.map((c) => (
              <li
                key={c.id}
                className='flex items-center justify-between gap-2 rounded-md border px-3 py-2'
              >
                <span className='shrink-0'>{c.name}</span>
                {manage ? (
                  <Select
                    value={c.scale}
                    onValueChange={(v) =>
                      void examsApi
                        .classScale(c.id, v)
                        .then(() =>
                          client.invalidateQueries({
                            queryKey: ['exams', 'setup'],
                          })
                        )
                        .catch((e: unknown) => failed(e, t('app.error')))
                    }
                  >
                    <SelectTrigger
                      className='w-48 max-w-full min-w-0 shrink'
                      aria-label={t('exams.grading.scaleFor', { name: c.name })}
                    >
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {setup.scales.map((s) => (
                        <SelectItem key={s.id} value={s.id}>
                          {s.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                ) : (
                  <span className='text-sm text-muted-foreground'>
                    {setup.scales.find((s) => s.id === c.scale)?.name}
                  </span>
                )}
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>

      {editing !== null && (
        <ScaleDialog
          scale={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={refresh}
        />
      )}
    </div>
  )
}

const emptyBand = (kind: ScaleKind): Band => ({
  label: '',
  remark: null,
  min_percent: kind === 'marks' ? 0 : null,
  points: null,
  is_pass: true,
})

function ScaleDialog({
  scale,
  onClose,
  onSaved,
}: {
  scale: Scale | null
  onClose: () => void
  onSaved: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [name, setName] = useState(scale?.name ?? '')
  const [kind, setKind] = useState<ScaleKind>(scale?.kind ?? 'marks')
  const [bands, setBands] = useState<Band[]>(
    scale?.bands ?? [emptyBand('marks'), emptyBand('marks')]
  )
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const change = (i: number, patch: Partial<Band>) =>
    setBands((list) => list.map((b, n) => (n === i ? { ...b, ...patch } : b)))

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    const clean = bands.map((b) => ({
      ...b,
      min_percent: kind === 'marks' ? b.min_percent : null,
    }))
    try {
      if (scale) await examsApi.updateScale(scale.id, { name, bands: clean })
      else await examsApi.addScale({ name, kind, bands: clean })
      toast.success(t('exams.saved'))
      await onSaved()
      onClose()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0)
        setErrors(fieldErrors(err.errors))
      else failed(err, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const bandError = Object.entries(errors).find(([k]) =>
    k.startsWith('bands')
  )?.[1]

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>
            {scale
              ? t('exams.grading.edit', { name: scale.name })
              : t('exams.grading.add')}
          </DialogTitle>
          <DialogDescription>{t('exams.grading.formHelp')}</DialogDescription>
        </DialogHeader>
        <form id='scale-form' className='grid gap-3' onSubmit={save}>
          <div className='grid gap-1'>
            <Label htmlFor='scale-name'>{t('exams.grading.name')}</Label>
            <Input
              id='scale-name'
              value={name}
              maxLength={60}
              aria-invalid={!!errors.name}
              onChange={(e) => setName(e.target.value)}
            />
            {errors.name && (
              <p className='text-sm text-destructive' role='alert'>
                {errors.name}
              </p>
            )}
          </div>
          {!scale && (
            <RadioGroup
              value={kind}
              onValueChange={(v) => setKind(v as ScaleKind)}
              aria-label={t('exams.grading.kind')}
            >
              {(['marks', 'words'] as const).map((k) => (
                <label key={k} className='flex items-center gap-2 text-sm'>
                  <RadioGroupItem value={k} />
                  {t(`exams.grading.kindHelp.${k}`)}
                </label>
              ))}
            </RadioGroup>
          )}
          <ul className='grid gap-2'>
            {bands.map((b, i) => (
              <li
                key={i}
                className='grid grid-cols-2 items-end gap-2 rounded-md border p-2 sm:grid-cols-[1fr_6rem_2fr_auto_auto]'
              >
                <div className='grid gap-1'>
                  <Label htmlFor={`band-label-${i}`}>
                    {t('exams.grading.grade')}
                  </Label>
                  <Input
                    id={`band-label-${i}`}
                    value={b.label}
                    maxLength={20}
                    onChange={(e) => change(i, { label: e.target.value })}
                  />
                </div>
                {kind === 'marks' && (
                  <div className='grid gap-1'>
                    <Label htmlFor={`band-min-${i}`}>
                      {t('exams.grading.from')}
                    </Label>
                    <Input
                      id={`band-min-${i}`}
                      type='number'
                      inputMode='decimal'
                      min={0}
                      max={100}
                      step={0.01}
                      value={b.min_percent ?? ''}
                      onChange={(e) =>
                        change(i, {
                          min_percent:
                            e.target.value === ''
                              ? null
                              : Number(e.target.value),
                        })
                      }
                    />
                  </div>
                )}
                <div className='grid gap-1'>
                  <Label htmlFor={`band-remark-${i}`}>
                    {t('exams.grading.remark')}
                  </Label>
                  <Input
                    id={`band-remark-${i}`}
                    value={b.remark ?? ''}
                    maxLength={80}
                    onChange={(e) =>
                      change(i, { remark: e.target.value || null })
                    }
                  />
                </div>
                <label className='flex h-9 items-center gap-2 text-sm'>
                  <Checkbox
                    checked={b.is_pass}
                    onCheckedChange={(on) =>
                      change(i, { is_pass: on === true })
                    }
                  />
                  {t('exams.grading.pass')}
                </label>
                <Button
                  type='button'
                  variant='ghost'
                  size='icon'
                  disabled={bands.length <= 2}
                  aria-label={t('exams.grading.removeGrade', {
                    name: b.label || i + 1,
                  })}
                  onClick={() =>
                    setBands((list) => list.filter((_, n) => n !== i))
                  }
                >
                  <Trash2 />
                </Button>
              </li>
            ))}
          </ul>
          <div>
            <Button
              type='button'
              variant='outline'
              size='sm'
              disabled={bands.length >= 20}
              onClick={() => setBands((list) => [...list, emptyBand(kind)])}
            >
              <Plus /> {t('exams.grading.addGrade')}
            </Button>
          </div>
          {bandError && (
            <p className='text-sm text-destructive' role='alert'>
              {bandError}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='scale-form' disabled={busy}>
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
