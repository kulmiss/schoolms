import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Eye } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, post } from '@/lib/api'
import { reloadTo } from '@/lib/reload-to'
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
import { Textarea } from '@/components/ui/textarea'

interface Member {
  id: string
  name: string
  email: string | null
  owner: boolean
  roles: string[]
}

/** "Log in as" a person of this school (D162): owner only, 60 minutes, private log. */
export function ViewAsButton({ school }: { school: string }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)

  return (
    <>
      <Button size='sm' variant='outline' onClick={() => setOpen(true)}>
        <Eye aria-hidden />
        {t('viewAs.button')}
      </Button>
      {open && <ViewAsDialog school={school} onClose={() => setOpen(false)} />}
    </>
  )
}

function ViewAsDialog({
  school,
  onClose,
}: {
  school: string
  onClose: () => void
}) {
  const { t } = useTranslation()
  const [typed, setTyped] = useState('')
  const [search, setSearch] = useState('')
  const [picked, setPicked] = useState<Member | null>(null)
  const [reason, setReason] = useState('')
  const [starting, setStarting] = useState(false)

  useEffect(() => {
    const id = setTimeout(() => setSearch(typed.trim()), 300)
    return () => clearTimeout(id)
  }, [typed])

  const members = useQuery({
    queryKey: ['platform', 'members', school, search],
    queryFn: () =>
      get<{ data: Member[] }>(
        `/platform/schools/${school}/members${search ? `?search=${encodeURIComponent(search)}` : ''}`
      ),
  })

  async function start() {
    if (!picked) return
    setStarting(true)
    try {
      await post(`/platform/schools/${school}/view-as`, {
        user: picked.id,
        reason: reason.trim(),
      })
      // A full reload: nothing of Super Admin stays in memory while viewing as someone.
      reloadTo('/')
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
      setStarting(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90svh] overflow-y-auto'>
        <DialogHeader>
          <DialogTitle>{t('viewAs.title')}</DialogTitle>
          <DialogDescription>{t('viewAs.desc')}</DialogDescription>
        </DialogHeader>
        <div className='space-y-4'>
          <Input
            value={typed}
            onChange={(e) => setTyped(e.target.value)}
            placeholder={t('viewAs.search')}
            aria-label={t('viewAs.search')}
          />
          <ul
            className='max-h-60 divide-y overflow-y-auto rounded-md border'
            aria-label={t('viewAs.people')}
          >
            {(members.data?.data ?? []).map((m) => (
              <li key={m.id}>
                <button
                  type='button'
                  aria-pressed={picked?.id === m.id}
                  onClick={() => setPicked(m)}
                  className='w-full px-3 py-2 text-start hover:bg-muted aria-pressed:bg-muted'
                >
                  <span className='block font-medium'>
                    {m.name}
                    {m.owner && (
                      <span className='ms-2 text-xs text-muted-foreground'>
                        {t('viewAs.owner')}
                      </span>
                    )}
                  </span>
                  <span className='block text-sm break-words text-muted-foreground'>
                    {[m.email, ...m.roles.map((r) => t(r))]
                      .filter(Boolean)
                      .join(' · ')}
                  </span>
                </button>
              </li>
            ))}
            {members.data?.data.length === 0 && (
              <li className='px-3 py-2 text-sm text-muted-foreground'>
                {t('viewAs.nobody')}
              </li>
            )}
          </ul>
          <div className='space-y-2'>
            <Label htmlFor='view-as-reason'>{t('admin.school.reason')}</Label>
            <Textarea
              id='view-as-reason'
              value={reason}
              maxLength={500}
              placeholder={t('viewAs.reasonHint')}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
        </div>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button
            onClick={() => void start()}
            disabled={!picked || reason.trim().length < 3 || starting}
          >
            {picked
              ? t('viewAs.start', { name: picked.name })
              : t('viewAs.pick')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
