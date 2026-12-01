import { useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Camera } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, getBlob, upload } from '@/lib/api'
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { type Student } from './api'

const initials = (s: Student) =>
  `${s.first_name.charAt(0)}${s.last_name.charAt(0)}`.toUpperCase()

/** Picture addresses made in this tab, one per student; the old one is freed when a new photo comes. */
const photoUrls = new Map<string, string>()

/** The private photo, read with the session (there is no public address). */
function usePhotoUrl(student: Student): string | null {
  const photo = useQuery({
    queryKey: ['students', 'photo', student.id, student.photo],
    queryFn: async () => {
      const url = URL.createObjectURL(
        await getBlob(`/students/${student.id}/photo`)
      )
      const old = photoUrls.get(student.id)
      if (old) URL.revokeObjectURL(old)
      photoUrls.set(student.id, url)
      return url
    },
    enabled: student.photo !== null,
    staleTime: Infinity,
  })
  return student.photo === null ? null : (photo.data ?? null)
}

export function StudentPhoto({
  student,
  canManage,
  onChanged,
}: {
  student: Student
  canManage: boolean
  onChanged: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const url = usePhotoUrl(student)
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const [removing, setRemoving] = useState(false)

  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  async function send(file: File) {
    const form = new FormData()
    form.append('photo', file)
    setBusy(true)
    try {
      await upload(`/students/${student.id}/photo`, form)
      await onChanged()
      toast.success(t('photo.saved'))
    } catch (e) {
      failed(e)
    } finally {
      setBusy(false)
    }
  }

  const picture = (
    <Avatar className='size-16 sm:size-20'>
      {url && (
        <AvatarImage src={url} alt={t('photo.of', { name: student.name })} />
      )}
      <AvatarFallback className='text-lg'>{initials(student)}</AvatarFallback>
    </Avatar>
  )

  if (!canManage) return picture

  return (
    <>
      <DropdownMenu modal={false}>
        <DropdownMenuTrigger
          className='relative rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
          aria-label={t('photo.change', { name: student.name })}
          disabled={busy}
        >
          {picture}
          <span className='absolute -end-1 -bottom-1 rounded-full border bg-background p-1'>
            <Camera className='size-3.5' />
          </span>
        </DropdownMenuTrigger>
        <DropdownMenuContent align='start'>
          <DropdownMenuItem onSelect={() => input.current?.click()}>
            {t('photo.choose')}
          </DropdownMenuItem>
          {student.photo && (
            <DropdownMenuItem
              variant='destructive'
              onSelect={() => setRemoving(true)}
            >
              {t('photo.remove')}
            </DropdownMenuItem>
          )}
        </DropdownMenuContent>
      </DropdownMenu>
      {/* On phones this offers the camera too. The server cuts the middle square. */}
      <input
        ref={input}
        type='file'
        accept='image/jpeg,image/png,image/webp'
        className='hidden'
        data-testid='photo-input'
        onChange={(e) => {
          const file = e.target.files?.[0]
          e.target.value = ''
          if (file) void send(file)
        }}
      />
      <ConfirmDialog
        open={removing}
        onOpenChange={setRemoving}
        title={t('photo.remove')}
        desc={t('photo.removeText', { name: student.name })}
        destructive
        confirmText={t('photo.remove')}
        handleConfirm={() => {
          setRemoving(false)
          del(`/students/${student.id}/photo`)
            .then(() => onChanged())
            .catch(failed)
        }}
      />
    </>
  )
}
