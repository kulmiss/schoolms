import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { SchoolDateField } from '@/components/school-date-field'

export type FieldValue = string | boolean

export type EntityField = {
  name: string
  label: string
  type?:
    'text' | 'number' | 'date' | 'time' | 'select' | 'textarea' | 'checkbox'
  options?: { value: string; label: string }[]
  /** For selects: allow "none" (sends null). */
  optional?: boolean
  /** What the empty choice means here, for example "All branches". */
  noneLabel?: string
  hint?: string
  autoComplete?: string
}

type Props = {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description?: string
  fields: EntityField[]
  initial: Record<string, FieldValue>
  submitText?: string
  /** Throw an ApiError to show the server's messages under the fields. */
  onSubmit: (values: Record<string, FieldValue | null>) => Promise<void>
}

const NONE = '__none__'

/** A simple add/edit dialog. Server validation errors show under each field. */
export function EntityDialog(props: Props) {
  // A new key resets the form each time the dialog opens with other values.
  return props.open ? <EntityDialogBody {...props} /> : null
}

function EntityDialogBody({
  onOpenChange,
  title,
  description,
  fields,
  initial,
  submitText,
  onSubmit,
}: Props) {
  const { t } = useTranslation()
  const [values, setValues] = useState<Record<string, FieldValue>>(initial)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  const set = (name: string, value: FieldValue) =>
    setValues((v) => ({ ...v, [name]: value }))

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    try {
      const out: Record<string, FieldValue | null> = {}
      for (const f of fields) {
        const v = values[f.name] ?? ''
        out[f.name] =
          f.type === 'checkbox'
            ? Boolean(v)
            : v === '' || v === NONE
              ? null
              : f.type === 'number'
                ? String(v)
                : v
      }
      await onSubmit(out)
      onOpenChange(false)
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(err.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      } else {
        toast.error(err instanceof ApiError ? err.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className='max-h-[90svh] overflow-y-auto'>
        <form onSubmit={(e) => void submit(e)} noValidate>
          <DialogHeader>
            <DialogTitle>{title}</DialogTitle>
            {description && (
              <DialogDescription>{description}</DialogDescription>
            )}
          </DialogHeader>
          <div className='my-4 space-y-4'>
            {fields.map((f) => {
              const id = `field-${f.name}`
              const error = errors[f.name]
              const value = values[f.name] ?? ''
              return (
                <div key={f.name} className='space-y-2'>
                  {f.type === 'checkbox' ? (
                    <div className='flex items-center gap-2'>
                      <Checkbox
                        id={id}
                        checked={Boolean(value)}
                        onCheckedChange={(c) => set(f.name, c === true)}
                      />
                      <Label htmlFor={id}>{f.label}</Label>
                    </div>
                  ) : (
                    <Label htmlFor={id}>{f.label}</Label>
                  )}
                  {f.type === 'date' ? (
                    <SchoolDateField
                      id={id}
                      value={String(value)}
                      invalid={!!error}
                      onChange={(iso) => set(f.name, iso)}
                    />
                  ) : f.type === 'select' ? (
                    <Select
                      value={String(value) || (f.optional ? NONE : '')}
                      onValueChange={(v) => set(f.name, v)}
                    >
                      <SelectTrigger
                        id={id}
                        className='w-full'
                        aria-invalid={!!error || undefined}
                      >
                        <SelectValue placeholder={t('ui.choose')} />
                      </SelectTrigger>
                      <SelectContent>
                        {f.optional && (
                          <SelectItem value={NONE}>
                            {f.noneLabel ?? t('ui.none')}
                          </SelectItem>
                        )}
                        {f.options?.map((o) => (
                          <SelectItem key={o.value} value={o.value}>
                            {o.label}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  ) : f.type === 'textarea' ? (
                    <Textarea
                      id={id}
                      value={String(value)}
                      aria-invalid={!!error || undefined}
                      onChange={(e) => set(f.name, e.target.value)}
                    />
                  ) : f.type === 'checkbox' ? null : (
                    <Input
                      id={id}
                      type={
                        f.type === 'number'
                          ? 'number'
                          : f.type === 'time'
                            ? 'time'
                            : 'text'
                      }
                      inputMode={f.type === 'number' ? 'numeric' : undefined}
                      autoComplete={f.autoComplete ?? 'off'}
                      value={String(value)}
                      aria-invalid={!!error || undefined}
                      onChange={(e) => set(f.name, e.target.value)}
                    />
                  )}
                  {f.hint && !error && (
                    <p className='text-xs text-muted-foreground'>{f.hint}</p>
                  )}
                  {error && (
                    <p className='text-sm text-destructive' role='alert'>
                      {error}
                    </p>
                  )}
                </div>
              )
            })}
          </div>
          <DialogFooter>
            <Button
              type='button'
              variant='outline'
              onClick={() => onOpenChange(false)}
            >
              {t('app.cancel')}
            </Button>
            <Button type='submit' disabled={busy}>
              {submitText ?? t('app.save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
