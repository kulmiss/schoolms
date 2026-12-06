import { type QueryClient } from '@tanstack/react-query'
import { ApiError, NetworkError } from '@/lib/api'
import { readStored, writeStored } from '@/lib/offline-store'
import { personalKey, sessionQuery } from '@/lib/session'
import type { Me } from '@/lib/types'
import { examsApi, type MarkInput, type SheetRef } from './api'

/** A mark sheet saved on this phone while offline, waiting to be sent. */
export interface PendingMarks {
  /** Also the save id: sending it twice saves it once. */
  id: string
  ref: SheetRef
  label: string
  marks: MarkInput[]
  /** The version the teacher opened: an older copy is refused, never written over. */
  base_version: number
  saved_at: string
  /** Why the school refused it (it stays until the teacher removes it). */
  error: string | null
}

const NAME = 'exams.outbox'

export const marksOutboxKey = ['exams', 'outbox'] as const

const same = (a: SheetRef, b: SheetRef) =>
  a.sheet === b.sheet && a.section === b.section

/** `scope` = personalKey(me, ''): the saves of one person in one school. */
export async function pendingMarks(scope: string): Promise<PendingMarks[]> {
  return (await readStored<PendingMarks[]>(scope + NAME)) ?? []
}

async function store(scope: string, items: PendingMarks[]): Promise<void> {
  await writeStored(scope + NAME, items)
}

/** Keeps a save for later; a newer save of the same sheet replaces the older one. */
export async function keepMarks(
  scope: string,
  item: PendingMarks
): Promise<void> {
  const items = (await pendingMarks(scope)).filter(
    (i) => !same(i.ref, item.ref)
  )
  await store(scope, [...items, item])
}

export async function discardMarks(scope: string, id: string): Promise<void> {
  await store(
    scope,
    (await pendingMarks(scope)).filter((i) => i.id !== id)
  )
}

export function pendingSheet(
  items: PendingMarks[],
  ref: SheetRef
): PendingMarks | undefined {
  return items.find((i) => same(i.ref, ref))
}

/**
 * Sends every waiting sheet, oldest first. No internet: stop and try later.
 * Refused (for example the marks changed meanwhile, or results are published):
 * keep it with the reason, so the teacher sees it, and go on with the next.
 */
export async function sendWaitingMarks(client: QueryClient): Promise<void> {
  const me = client.getQueryData<Me | null>(sessionQuery.queryKey)
  if (!me?.current_school) return
  const scope = personalKey(me, '')
  let items = await pendingMarks(scope)
  if (!items.some((i) => i.error === null)) return

  for (const item of items.filter((i) => i.error === null)) {
    try {
      await examsApi.saveMarks(item.ref, item.marks, item.id, item.base_version)
      items = items.filter((i) => i.id !== item.id)
    } catch (error) {
      if (error instanceof NetworkError) break
      const reason = error instanceof ApiError ? error.message : String(error)
      items = items.map((i) => (i.id === item.id ? { ...i, error: reason } : i))
    }
  }

  await store(scope, items)
  await client.invalidateQueries({ queryKey: ['exams'] })
}
