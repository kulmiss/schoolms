import { useState } from 'react'
import {
  Download,
  FileText,
  Image as ImageIcon,
  Plus,
  Trash2,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, downloadFile, upload } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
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
import { ConfirmDialog } from '@/components/confirm-dialog'
import { DOCUMENT_TYPES, type Student, type StudentDocument } from './api'

/** Most a file may be (the server checks this too). */
const MAX_BYTES = 10 * 1024 * 1024

function fileSize(bytes: number | null): string {
  if (bytes === null) return ''
  if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

const extension = (mime: string | null) =>
  mime === 'application/pdf' ? 'pdf' : 'webp'

export function Documents({
  student,
  onChanged,
}: {
  student: Student
  onChanged: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const { dateTime } = useDates()
  const [adding, setAdding] = useState(false)
  const [removing, setRemoving] = useState<StudentDocument | null>(null)
  const canEdit = student.can.edit_documents
  const documents = student.documents ?? []

  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  return (
    <div className='flex flex-col gap-4'>
      <div className='flex flex-wrap items-center justify-between gap-2'>
        <p className='text-sm text-muted-foreground'>
          {t('documents.private')}
        </p>
        {canEdit && (
          <Button onClick={() => setAdding(true)}>
            <Plus /> {t('documents.add')}
          </Button>
        )}
      </div>

      {documents.length === 0 ? (
        <p className='text-muted-foreground'>{t('documents.none')}</p>
      ) : (
        <Card className='py-0'>
          <CardContent className='px-0'>
            <ul className='divide-y'>
              {documents.map((d) => (
                <li key={d.id} className='flex items-center gap-3 p-3'>
                  {d.mime === 'application/pdf' ? (
                    <FileText className='size-5 shrink-0 text-muted-foreground' />
                  ) : (
                    <ImageIcon className='size-5 shrink-0 text-muted-foreground' />
                  )}
                  <div className='min-w-0 flex-1'>
                    <p className='truncate font-medium'>{d.title}</p>
                    <p className='text-xs text-muted-foreground'>
                      {t(`documents.types.${d.type}`)} · {fileSize(d.size)}
                      {d.added_at && ` · ${dateTime(d.added_at)}`}
                    </p>
                  </div>
                  <Button
                    variant='ghost'
                    size='icon'
                    aria-label={t('documents.download', { title: d.title })}
                    onClick={() =>
                      downloadFile(
                        `/student-documents/${d.id}/download`,
                        `${d.title}.${extension(d.mime)}`
                      ).catch(failed)
                    }
                  >
                    <Download />
                  </Button>
                  {canEdit && (
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('documents.delete', { title: d.title })}
                      onClick={() => setRemoving(d)}
                    >
                      <Trash2 />
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}

      {adding && (
        <AddDocument
          student={student}
          onClose={() => setAdding(false)}
          onAdded={onChanged}
        />
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('documents.deleteTitle', { title: removing?.title ?? '' })}
        desc={t('documents.deleteText')}
        destructive
        confirmText={t('app.delete')}
        handleConfirm={() => {
          const d = removing
          setRemoving(null)
          if (d)
            del(`/student-documents/${d.id}`)
              .then(() => onChanged())
              .catch(failed)
        }}
      />
    </div>
  )
}

function AddDocument({
  student,
  onClose,
  onAdded,
}: {
  student: Student
  onClose: () => void
  onAdded: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [type, setType] = useState('birth_certificate')
  const [title, setTitle] = useState(t('documents.types.birth_certificate'))
  const [titleTouched, setTitleTouched] = useState(false)
  const [file, setFile] = useState<File | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    const found: Record<string, string> = {}
    if (!file) found.file = t('documents.chooseFile')
    else if (file.size > MAX_BYTES) found.file = t('documents.tooBig')
    if (!title.trim()) found.title = t('documents.titleRequired')
    setErrors(found)
    if (!file || Object.keys(found).length > 0) return

    const form = new FormData()
    form.append('file', file)
    form.append('type', type)
    form.append('title', title.trim())
    setBusy(true)
    try {
      await upload(`/students/${student.id}/documents`, form)
      await onAdded()
      toast.success(t('documents.added'))
      onClose()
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
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form
          onSubmit={(e) => void submit(e)}
          noValidate
          className='grid gap-4'
        >
          <DialogHeader>
            <DialogTitle>{t('documents.add')}</DialogTitle>
            <DialogDescription>{t('documents.help')}</DialogDescription>
          </DialogHeader>
          <div className='grid gap-2'>
            <Label htmlFor='doc-type'>{t('documents.type')}</Label>
            <Select
              value={type}
              onValueChange={(v) => {
                setType(v)
                if (!titleTouched) setTitle(t(`documents.types.${v}`))
              }}
            >
              <SelectTrigger id='doc-type' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {DOCUMENT_TYPES.map((k) => (
                  <SelectItem key={k} value={k}>
                    {t(`documents.types.${k}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='doc-title'>{t('documents.titleLabel')}</Label>
            <Input
              id='doc-title'
              value={title}
              maxLength={120}
              aria-invalid={Boolean(errors.title)}
              onChange={(e) => {
                setTitle(e.target.value)
                setTitleTouched(true)
              }}
            />
            {errors.title && (
              <p className='text-sm text-destructive'>{errors.title}</p>
            )}
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='doc-file'>{t('documents.file')}</Label>
            <Input
              id='doc-file'
              type='file'
              accept='application/pdf,image/jpeg,image/png,image/webp'
              aria-invalid={Boolean(errors.file)}
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            />
            <p className='text-xs text-muted-foreground'>
              {t('documents.fileHint')}
            </p>
            {errors.file && (
              <p className='text-sm text-destructive'>{errors.file}</p>
            )}
          </div>
          <DialogFooter>
            <Button type='button' variant='outline' onClick={onClose}>
              {t('app.cancel')}
            </Button>
            <Button type='submit' disabled={busy}>
              {busy ? t('documents.uploading') : t('documents.add')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
