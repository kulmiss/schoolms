import { NetworkError } from './api'
import { readStored, writeStored } from './offline-store'

/**
 * Loads from the server and keeps a copy on this device. Without internet it gives the
 * last copy instead, marked `offline: true` (so the page can say so). Other errors
 * (no right, not found) are never hidden behind an old copy.
 */
export async function withDeviceCopy<T extends object>(
  key: string,
  load: () => Promise<T>
): Promise<T & { offline: boolean }> {
  try {
    const data = await load()
    await writeStored(key, data).catch(() => undefined)
    return { ...data, offline: false }
  } catch (error) {
    if (error instanceof NetworkError) {
      const copy = await readStored<T>(key).catch(() => undefined)
      if (copy) return { ...copy, offline: true }
    }
    throw error
  }
}
