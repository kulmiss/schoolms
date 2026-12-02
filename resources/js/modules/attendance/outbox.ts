import { type QueryClient } from '@tanstack/react-query'
import { ApiError, NetworkError } from '@/lib/api'
import { readStored, writeStored } from '@/lib/offline-store'
import { personalKey, sessionQuery } from '@/lib/session'
import type { Me } from '@/lib/types'
import { attendanceApi, type Mark, type SheetQuery } from './api'

/** A list saved on this phone while offline, waiting to be sent. */
export interface PendingSave {
  /** Also the save id: sending it twice saves it once. */
  id: string
  query: SheetQuery
  label: string
  marks: Mark[]
  /** The version the teacher opened (0 = not taken yet): an older copy is refused. */
  base_version: number
  saved_at: string
  /** Why the school refused it (it stays until the teacher removes it). */
  error: string | null
}

const NAME = 'attendance.outbox'

export const outboxKey = ['attendance', 'outbox'] as const

function sameList(a: SheetQuery, b: SheetQuery): boolean {
  return (
    a.section === b.section &&
    a.date === b.date &&
    (a.lesson ?? '') === (b.lesson ?? '')
  )
}

/** `scope` = personalKey(me, ''): the saves of one person in one school. */
export async function pendingSaves(scope: string): Promise<PendingSave[]> {
  return (await readStored<PendingSave[]>(scope + NAME)) ?? []
}

async function store(scope: string, items: PendingSave[]): Promise<void> {
  await writeStored(scope + NAME, items)
}

/** Keeps a save for later; a newer save of the same list replaces the older one. */
export async function keepForLater(
  scope: string,
  item: PendingSave
): Promise<void> {
  const items = (await pendingSaves(scope)).filter(
    (i) => !sameList(i.query, item.query)
  )
  await store(scope, [...items, item])
}

export async function discard(scope: string, id: string): Promise<void> {
  await store(
    scope,
    (await pendingSaves(scope)).filter((i) => i.id !== id)
  )
}

export function pendingFor(
  items: PendingSave[],
  query: SheetQuery
): PendingSave | undefined {
  return items.find((i) => sameList(i.query, query))
}

/**
 * Sends every waiting save, oldest first. No internet: stop and try later.
 * Refused by the school (for example someone changed the list meanwhile): keep it with
 * the reason, so the teacher sees it, and go on with the next.
 */
export async function sendWaiting(client: QueryClient): Promise<void> {
  const me = client.getQueryData<Me | null>(sessionQuery.queryKey)
  if (!me?.current_school) return
  const scope = personalKey(me, '')
  let items = await pendingSaves(scope)
  if (!items.some((i) => i.error === null)) return

  for (const item of items.filter((i) => i.error === null)) {
    try {
      await attendanceApi.save(
        item.query,
        item.marks,
        item.id,
        item.base_version,
        item.saved_at
      )
      items = items.filter((i) => i.id !== item.id)
    } catch (error) {
      if (error instanceof NetworkError) break
      const reason = error instanceof ApiError ? error.message : String(error)
      items = items.map((i) => (i.id === item.id ? { ...i, error: reason } : i))
    }
  }

  await store(scope, items)
  await client.invalidateQueries({ queryKey: ['attendance'] })
}
