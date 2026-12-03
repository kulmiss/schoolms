import { useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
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
import { ConfirmDialog } from '@/components/confirm-dialog'
import {
  certificatesApi,
  type PaperKind,
  type Template,
  type TemplateInput,
} from './api'

export function TemplatesTab() {
  const { t } = useTranslation()
  const can = useCan()
  const manage = can('certificates.manage')
  const client = useQueryClient()
  const templates = useQuery({
    queryKey: ['certificates', 'templates'],
    queryFn: certificatesApi.templates,
  })
  const [editing, setEditing] = useState<Template | 'new' | null>(null)
  const [removing, setRemoving] = useState<Template | null>(null)
  const [busy, setBusy] = useState(false)

  const data = templates.data
  if (!data) return null

  async function remove() {
    if (!removing) return
    setBusy(true)
    try {
      await certificatesApi.removeTemplate(removing.id)
      toast.success(t('certificates.deleted'))
      setRemoving(null)
      await client.invalidateQueries({
        queryKey: ['certificates', 'templates'],
      })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className='grid gap-4'>
      {manage && (
        <Button className='w-fit' onClick={() => setEditing('new')}>
          {t('certificates.add')}
        </Button>
      )}
      <ul className='grid gap-3 md:grid-cols-2'>
        {data.data.map((x) => (
          <li key={x.id} className='grid gap-2 rounded-lg border p-4'>
            <div className='flex flex-wrap items-center gap-2'>
              <h3 className='font-medium'>{x.name}</h3>
              <Badge variant='secondary'>
                {t(`certificates.kind.${x.kind}`)}
              </Badge>
              <Badge variant='outline'>{x.paper}</Badge>
              {x.built_in && (
                <Badge variant='outline'>{t('certificates.ready')}</Badge>
              )}
            </div>
            <p className='text-sm font-medium'>{x.title}</p>
            <p className='line-clamp-3 text-sm whitespace-pre-line text-muted-foreground'>
              {x.body}
            </p>
            {manage && (
              <div className='flex gap-2'>
                <Button
                  size='sm'
                  variant='outline'
                  aria-label={t('certificates.editFor', { name: x.name })}
                  onClick={() => setEditing(x)}
                >
                  {t('certificates.edit')}
                </Button>
                <Button
                  size='sm'
                  variant='ghost'
                  aria-label={t('certificates.deleteFor', { name: x.name })}
                  onClick={() => setRemoving(x)}
                >
                  {t('certificates.delete')}
                </Button>
              </div>
            )}
          </li>
        ))}
      </ul>
      {editing !== null && (
        <TemplateDialog
          template={editing === 'new' ? null : editing}
          placeholders={data.placeholders}
          onClose={() => setEditing(null)}
        />
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('certificates.deleteFor', { name: removing?.name })}
        desc={t('certificates.deleteHelp', { name: removing?.name })}
        confirmText={t('certificates.delete')}
        destructive
        isLoading={busy}
        handleConfirm={() => void remove()}
      />
    </div>
  )
}

function TemplateDialog({
  template,
  placeholders,
  onClose,
}: {
  template: Template | null
  placeholders: string[]
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [kind, setKind] = useState<PaperKind>(template?.kind ?? 'letter')
  const [name, setName] = useState(template?.name ?? '')
  const [title, setTitle] = useState(template?.title ?? '')
  const [body, setBody] = useState(template?.body ?? '')
  const [paper, setPaper] = useState<'A4' | 'Letter'>(template?.paper ?? 'A4')
  const [signers, setSigners] = useState<string[]>(() => {
    const list = [...(template?.signers ?? [])]
    while (list.length < 3) list.push('')
    return list
  })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const bodyRef = useRef<HTMLTextAreaElement>(null)

  /** Puts {key} where the cursor is in the text. */
  function insert(key: string) {
    const area = bodyRef.current
    const token = `{${key}}`
    const start = area?.selectionStart ?? body.length
    const end = area?.selectionEnd ?? body.length
    setBody(body.slice(0, start) + token + body.slice(end))
    // Back to the text after the new value is drawn, unless the person already moved on.
    const clicked = document.activeElement
    requestAnimationFrame(() => {
      const now = document.activeElement
      if (now !== clicked && now !== document.body) return
      area?.focus()
      area?.setSelectionRange(start + token.length, start + token.length)
    })
  }

  async function save() {
    setBusy(true)
    setErrors({})
    const input: TemplateInput = {
      name,
      title,
      body,
      paper,
      signers: signers.map((s) => s.trim()).filter((s) => s !== ''),
    }
    try {
      if (template) await certificatesApi.updateTemplate(template.id, input)
      else await certificatesApi.addTemplate({ ...input, kind })
      toast.success(t('certificates.saved'))
      await client.invalidateQueries({
        queryKey: ['certificates', 'templates'],
      })
      onClose()
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(e.errors).map(([k, m]) => [
              k.split('.')[0] ?? k,
              m[0] ?? '',
            ])
          )
        )
      } else {
        toast.error(e instanceof ApiError ? e.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>
            {template
              ? t('certificates.editFor', { name: template.name })
              : t('certificates.add')}
          </DialogTitle>
        </DialogHeader>
        <form
          id='template-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='flex flex-wrap gap-3'>
            {!template && (
              <div className='grid gap-1'>
                <Label htmlFor='tpl-kind'>{t('certificates.kindLabel')}</Label>
                <Select
                  value={kind}
                  onValueChange={(v) => setKind(v as PaperKind)}
                >
                  <SelectTrigger id='tpl-kind' className='w-36'>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value='certificate'>
                      {t('certificates.kind.certificate')}
                    </SelectItem>
                    <SelectItem value='letter'>
                      {t('certificates.kind.letter')}
                    </SelectItem>
                  </SelectContent>
                </Select>
              </div>
            )}
            <div className='grid gap-1'>
              <Label htmlFor='tpl-size'>{t('certificates.size')}</Label>
              <Select
                value={paper}
                onValueChange={(v) => setPaper(v as 'A4' | 'Letter')}
              >
                <SelectTrigger id='tpl-size' className='w-28'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value='A4'>A4</SelectItem>
                  <SelectItem value='Letter'>Letter</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
          <Field
            id='tpl-name'
            label={t('certificates.name')}
            error={errors.name}
          >
            <Input
              id='tpl-name'
              value={name}
              maxLength={80}
              onChange={(e) => setName(e.target.value)}
            />
          </Field>
          <Field
            id='tpl-title'
            label={t('certificates.heading')}
            error={errors.title}
          >
            <Input
              id='tpl-title'
              value={title}
              maxLength={120}
              onChange={(e) => setTitle(e.target.value)}
            />
          </Field>
          <Field
            id='tpl-body'
            label={t('certificates.body')}
            error={errors.body}
          >
            <p className='text-xs text-muted-foreground'>
              {kind === 'certificate'
                ? t('certificates.bodyHelpCertificate')
                : t('certificates.bodyHelpLetter')}
            </p>
            <Textarea
              id='tpl-body'
              ref={bodyRef}
              rows={6}
              maxLength={3000}
              value={body}
              onChange={(e) => setBody(e.target.value)}
            />
          </Field>
          <div className='grid gap-1'>
            <span className='text-sm'>{t('certificates.insert')}</span>
            <div className='flex flex-wrap gap-1'>
              {placeholders.map((key) => (
                <Button
                  key={key}
                  type='button'
                  size='sm'
                  variant='outline'
                  title={`{${key}}`}
                  onClick={() => insert(key)}
                >
                  {t(`certificates.placeholder.${key}`, { defaultValue: key })}
                </Button>
              ))}
            </div>
          </div>
          <fieldset className='grid gap-2'>
            <legend className='mb-1 text-sm'>
              {t('certificates.signers')}
            </legend>
            <div className='flex flex-wrap gap-2'>
              {signers.map((s, i) => (
                <Input
                  key={i}
                  className='w-44'
                  aria-label={t('certificates.signer', { n: i + 1 })}
                  value={s}
                  maxLength={40}
                  onChange={(e) =>
                    setSigners((list) =>
                      list.map((v, j) => (j === i ? e.target.value : v))
                    )
                  }
                />
              ))}
            </div>
            {errors.signers && (
              <p className='text-sm text-destructive'>{errors.signers}</p>
            )}
          </fieldset>
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='template-form' disabled={busy}>
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function Field({
  id,
  label,
  error,
  children,
}: {
  id: string
  label: string
  error?: string
  children: React.ReactNode
}) {
  return (
    <div className='grid gap-1'>
      <Label htmlFor={id}>{label}</Label>
      {children}
      {error && (
        <p className='text-sm text-destructive' role='alert'>
          {error}
        </p>
      )}
    </div>
  )
}
