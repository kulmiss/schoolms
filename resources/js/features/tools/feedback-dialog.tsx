import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, upload } from '@/lib/api'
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

type Kind = 'bug' | 'idea' | 'other'

/** The feedback / bug button (brief): goes to SchoolMS, with an optional screenshot. */
export function FeedbackDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const [kind, setKind] = useState<Kind>('bug')
  const [message, setMessage] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [sending, setSending] = useState(false)

  async function send() {
    setSending(true)
    const form = new FormData()
    form.append('kind', kind)
    form.append('message', message.trim())
    // Only the page path: never the query part of the link.
    form.append('page', window.location.pathname)
    if (file) form.append('screenshot', file)
    try {
      await upload('/feedback', form)
      toast.success(t('feedback.sent'))
      setMessage('')
      setFile(null)
      onOpenChange(false)
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSending(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t('feedback.title')}</DialogTitle>
          <DialogDescription>{t('feedback.desc')}</DialogDescription>
        </DialogHeader>
        <div className='space-y-4'>
          <div className='space-y-2'>
            <Label htmlFor='feedback-kind'>{t('feedback.kind')}</Label>
            <Select value={kind} onValueChange={(v) => setKind(v as Kind)}>
              <SelectTrigger id='feedback-kind' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {(['bug', 'idea', 'other'] as const).map((k) => (
                  <SelectItem key={k} value={k}>
                    {t(`feedback.kinds.${k}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='space-y-2'>
            <Label htmlFor='feedback-message'>{t('feedback.message')}</Label>
            <Textarea
              id='feedback-message'
              rows={5}
              value={message}
              maxLength={2000}
              onChange={(e) => setMessage(e.target.value)}
            />
          </div>
          <div className='space-y-2'>
            <Label htmlFor='feedback-shot'>{t('feedback.screenshot')}</Label>
            <Input
              id='feedback-shot'
              type='file'
              accept='image/png,image/jpeg,image/webp'
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            />
          </div>
        </div>
        <DialogFooter>
          <Button variant='outline' onClick={() => onOpenChange(false)}>
            {t('app.cancel')}
          </Button>
          <Button
            onClick={() => void send()}
            disabled={sending || message.trim().length < 5}
          >
            {t('feedback.send')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
