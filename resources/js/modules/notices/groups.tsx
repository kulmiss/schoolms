import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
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
import { ConfirmDialog } from '@/components/confirm-dialog'
import { type GroupDetail, noticesApi } from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Named lists of students and staff to send notices to (D127). */
export function GroupsTab() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const groups = useQuery({
    queryKey: ['notices', 'groups'],
    queryFn: noticesApi.groups,
  }).data?.data
  const [name, setName] = useState('')
  const [editing, setEditing] = useState<string | null>(null)
  const [removing, setRemoving] = useState<string | null>(null)
  const refresh = () => client.invalidateQueries({ queryKey: ['notices'] })

  return (
    <div className='grid gap-4'>
      <p className='text-sm text-muted-foreground'>
        {t('notices.groups.help')}
      </p>
      <form
        className='flex flex-wrap items-end gap-2'
        onSubmit={(e) => {
          e.preventDefault()
          if (name.trim() === '') return
          noticesApi
            .addGroup(name.trim())
            .then((g) => {
              setName('')
              void refresh()
              setEditing(g.id)
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      >
        <div className='grid gap-1'>
          <Label htmlFor='group-name'>{t('notices.groups.name')}</Label>
          <Input
            id='group-name'
            value={name}
            maxLength={80}
            onChange={(e) => setName(e.target.value)}
          />
        </div>
        <Button type='submit'>{t('notices.groups.add')}</Button>
      </form>
      {groups && groups.length === 0 && (
        <p className='text-muted-foreground'>{t('notices.groups.none')}</p>
      )}
      <ul className='grid gap-2' aria-label={t('notices.tabs.groups')}>
        {groups?.map((g) => (
          <li
            key={g.id}
            className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2'
          >
            <span className='min-w-0'>
              <span className='block font-medium break-words'>{g.name}</span>
              <span className='text-xs text-muted-foreground'>
                {t('notices.groups.counts', {
                  students: g.students,
                  staff: g.staff,
                })}
              </span>
            </span>
            <span className='flex gap-2'>
              <Button
                variant='outline'
                size='sm'
                onClick={() => setEditing(g.id)}
              >
                {t('notices.groups.edit')}
              </Button>
              <Button
                variant='outline'
                size='sm'
                onClick={() => setRemoving(g.id)}
              >
                {t('notices.groups.remove')}
              </Button>
            </span>
          </li>
        ))}
      </ul>
      {editing && (
        <GroupDialog
          id={editing}
          onClose={() => {
            setEditing(null)
            void refresh()
          }}
        />
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('notices.groups.removeTitle')}
        desc={t('notices.groups.removeDesc')}
        destructive
        confirmText={t('notices.groups.remove')}
        handleConfirm={() => {
          if (!removing) return
          noticesApi
            .removeGroup(removing)
            .then(() => {
              setRemoving(null)
              void refresh()
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </div>
  )
}

function GroupDialog({ id, onClose }: { id: string; onClose: () => void }) {
  const { t } = useTranslation()
  const loaded = useQuery({
    queryKey: ['notices', 'group', id],
    queryFn: () => noticesApi.group(id),
  }).data

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-xl'>
        <DialogHeader>
          <DialogTitle>{t('notices.groups.editTitle')}</DialogTitle>
        </DialogHeader>
        {loaded && <GroupForm group={loaded} onClose={onClose} />}
      </DialogContent>
    </Dialog>
  )
}

function GroupForm({
  group,
  onClose,
}: {
  group: GroupDetail
  onClose: () => void
}) {
  const { t } = useTranslation()
  const [name, setName] = useState(group.name)
  const [students, setStudents] = useState(group.students)
  const [staff, setStaff] = useState(group.staff)
  const [q, setQ] = useState('')
  const [busy, setBusy] = useState(false)
  const found = useQuery({
    queryKey: ['notices', 'people', q.trim()],
    queryFn: () => noticesApi.groupPeople(q.trim()),
    enabled: q.trim().length >= 2,
  }).data

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setBusy(true)
    try {
      if (name.trim() !== group.name)
        await noticesApi.renameGroup(group.id, name.trim())
      await noticesApi.setMembers(
        group.id,
        students.map((s) => s.id),
        staff.map((s) => s.id)
      )
      toast.success(t('notices.groups.saved'))
      onClose()
    } catch (err) {
      failed(err, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const people = [
    ...students.map((s) => ({
      key: `s${s.id}`,
      label: t('notices.groups.student', { name: s.name, number: s.number }),
      remove: () => setStudents((l) => l.filter((x) => x.id !== s.id)),
    })),
    ...staff.map((s) => ({
      key: `m${s.id}`,
      label: t('notices.groups.staffMember', { name: s.name }),
      remove: () => setStaff((l) => l.filter((x) => x.id !== s.id)),
    })),
  ]

  return (
    <form className='grid gap-4' onSubmit={save}>
      <div className='grid gap-1'>
        <Label htmlFor='group-rename'>{t('notices.groups.name')}</Label>
        <Input
          id='group-rename'
          value={name}
          maxLength={80}
          onChange={(e) => setName(e.target.value)}
        />
      </div>
      <div className='grid gap-1'>
        <Label htmlFor='group-find'>{t('notices.groups.find')}</Label>
        <Input
          id='group-find'
          value={q}
          onChange={(e) => setQ(e.target.value)}
        />
        {found && q.trim().length >= 2 && (
          <ul className='grid gap-1'>
            {found.students.map((s) => (
              <li key={s.id}>
                <Button
                  type='button'
                  variant='ghost'
                  className='h-auto w-full justify-start py-1 text-start whitespace-normal'
                  disabled={students.some((x) => x.id === s.id)}
                  onClick={() => setStudents((l) => [...l, s])}
                >
                  {t('notices.groups.student', {
                    name: s.name,
                    number: s.number,
                  })}
                </Button>
              </li>
            ))}
            {found.staff.map((s) => (
              <li key={s.id}>
                <Button
                  type='button'
                  variant='ghost'
                  className='h-auto w-full justify-start py-1 text-start whitespace-normal'
                  disabled={staff.some((x) => x.id === s.id)}
                  onClick={() => setStaff((l) => [...l, s])}
                >
                  {t('notices.groups.staffMember', { name: s.name })}
                </Button>
              </li>
            ))}
            {found.students.length === 0 && found.staff.length === 0 && (
              <li className='text-sm text-muted-foreground'>
                {t('notices.groups.nobody')}
              </li>
            )}
          </ul>
        )}
      </div>
      <ul className='grid gap-1' aria-label={t('notices.groups.members')}>
        {people.length === 0 && (
          <li className='text-sm text-muted-foreground'>
            {t('notices.groups.empty')}
          </li>
        )}
        {people.map((p) => (
          <li
            key={p.key}
            className='flex items-center justify-between gap-2 rounded-md border px-2 py-1 text-sm'
          >
            <span className='min-w-0 break-words'>{p.label}</span>
            <Button
              type='button'
              variant='ghost'
              size='icon'
              className='size-6 shrink-0'
              aria-label={t('notices.groups.take', { name: p.label })}
              onClick={p.remove}
            >
              <X aria-hidden />
            </Button>
          </li>
        ))}
      </ul>
      <DialogFooter>
        <Button type='button' variant='outline' onClick={onClose}>
          {t('app.cancel')}
        </Button>
        <Button type='submit' disabled={busy || name.trim() === ''}>
          {t('notices.groups.save')}
        </Button>
      </DialogFooter>
    </form>
  )
}
