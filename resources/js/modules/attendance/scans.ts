import { type QueryClient } from '@tanstack/react-query'
import { NetworkError } from '@/lib/api'
import { readStored, writeStored } from '@/lib/offline-store'
import { personalKey, sessionQuery } from '@/lib/session'
import type { Me } from '@/lib/types'
import { attendanceApi } from './api'

/** A gate scan made without internet, sent later with the time it was scanned. */
export interface WaitingScan {
  code: string
  scanned_at: string
}

const NAME = 'attendance.scans'

export const scansKey = ['attendance', 'scans'] as const

export async function waitingScans(scope: string): Promise<WaitingScan[]> {
  return (await readStored<WaitingScan[]>(scope + NAME)) ?? []
}

export async function keepScan(
  scope: string,
  scan: WaitingScan
): Promise<void> {
  await writeStored(scope + NAME, [...(await waitingScans(scope)), scan])
}

/**
 * Sends waiting scans in order. No internet: stop. A refused scan (old card, closed day,
 * a scan from an earlier day) is dropped: the kiosk cannot show it any more.
 */
export async function sendScans(client: QueryClient): Promise<void> {
  const me = client.getQueryData<Me | null>(sessionQuery.queryKey)
  if (!me?.current_school) return
  const scope = personalKey(me, '')
  let left = await waitingScans(scope)
  if (left.length === 0) return

  while (left.length > 0) {
    const [scan] = left
    if (!scan) break
    try {
      await attendanceApi.scan(scan.code, scan.scanned_at)
    } catch (error) {
      if (error instanceof NetworkError) break
    }
    left = left.slice(1)
  }

  await writeStored(scope + NAME, left)
  await client.invalidateQueries({ queryKey: ['attendance'] })
}
