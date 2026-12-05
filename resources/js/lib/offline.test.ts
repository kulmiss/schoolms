import { QueryClient } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError, get, NetworkError } from './api'
import { registerSync, runSyncs } from './background-sync'
import { withDeviceCopy } from './offline-copy'
import { clearStored, readStored, writeStored } from './offline-store'

beforeEach(async () => {
  await clearStored()
  vi.unstubAllGlobals()
})

describe('offline helpers', () => {
  it('reports "no internet" as a NetworkError, not a server answer', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockRejectedValue(new TypeError('Failed to fetch'))
    )
    await expect(get('/anything')).rejects.toBeInstanceOf(NetworkError)
  })

  it('keeps a copy of what it loads and gives it back offline', async () => {
    const load = vi
      .fn()
      .mockResolvedValueOnce({ n: 1 })
      .mockRejectedValueOnce(new NetworkError())
    expect(await withDeviceCopy('k', load)).toEqual({ n: 1, offline: false })
    expect(await withDeviceCopy('k', load)).toEqual({ n: 1, offline: true })
  })

  it('never hides a refusal behind an old copy, and fails offline without a copy', async () => {
    await writeStored('k', { n: 1 })
    await expect(
      withDeviceCopy('k', () => Promise.reject(new ApiError(403, 'No')))
    ).rejects.toBeInstanceOf(ApiError)
    await expect(
      withDeviceCopy('other', () => Promise.reject(new NetworkError()))
    ).rejects.toBeInstanceOf(NetworkError)
  })

  it('runs each sync job once even when asked twice at the same time', async () => {
    let calls = 0
    let release = () => {}
    registerSync('test', () => {
      calls += 1
      return new Promise<void>((resolve) => {
        release = resolve
      })
    })
    const client = new QueryClient()
    const first = runSyncs(client)
    const second = runSyncs(client)
    release()
    await Promise.all([first, second])
    expect(calls).toBe(1)
    registerSync('test', async () => undefined)
  })

  it('clears everything at sign-out', async () => {
    await writeStored('a', 1)
    await clearStored()
    expect(await readStored('a')).toBeUndefined()
  })
})
