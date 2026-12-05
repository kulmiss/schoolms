import { useEffect } from 'react'
import { type QueryClient, useQueryClient } from '@tanstack/react-query'

type Job = (client: QueryClient) => Promise<void>

const jobs = new Map<string, Job>()
let running: Promise<void> | null = null

/**
 * A module job that sends work saved on this device while offline (for example
 * attendance). Modules register it in their boot.ts, which the app loads at start.
 */
export function registerSync(name: string, job: Job): void {
  jobs.set(name, job)
}

/** Runs every job once; a run already going is reused, never doubled. */
export function runSyncs(client: QueryClient): Promise<void> {
  running ??= (async () => {
    for (const job of jobs.values()) {
      await job(client).catch(() => undefined)
    }
  })().finally(() => {
    running = null
  })
  return running
}

/** While signed in: on start, when the internet comes back, and every minute. */
export function useBackgroundSync(): void {
  const client = useQueryClient()
  useEffect(() => {
    const run = () => {
      if (navigator.onLine) void runSyncs(client)
    }
    run()
    window.addEventListener('online', run)
    const timer = window.setInterval(run, 60_000)
    return () => {
      window.removeEventListener('online', run)
      window.clearInterval(timer)
    }
  }, [client])
}
