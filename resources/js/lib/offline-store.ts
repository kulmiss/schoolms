/**
 * A small key-value store on this device (IndexedDB), for working without internet:
 * the last loaded lists and the saves waiting to be sent. Everything is removed at
 * sign-out. Where IndexedDB is missing (old browsers, tests) it keeps values in memory.
 */
const DB = 'schoolms'
const STORE = 'kv'
const memory = new Map<string, unknown>()

function open(): Promise<IDBDatabase> | null {
  if (typeof indexedDB === 'undefined') return null
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(DB, 1)
    request.onupgradeneeded = () => request.result.createObjectStore(STORE)
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error)
  })
}

async function run<T>(
  mode: IDBTransactionMode,
  work: (store: IDBObjectStore) => IDBRequest
): Promise<T> {
  const db = await open()
  if (!db) throw new Error('no indexedDB')
  return new Promise<T>((resolve, reject) => {
    const request = work(db.transaction(STORE, mode).objectStore(STORE))
    request.onsuccess = () => resolve(request.result as T)
    request.onerror = () => reject(request.error)
  })
}

export async function readStored<T>(key: string): Promise<T | undefined> {
  if (typeof indexedDB === 'undefined') return memory.get(key) as T | undefined
  return run<T | undefined>('readonly', (s) => s.get(key))
}

export async function writeStored(key: string, value: unknown): Promise<void> {
  if (typeof indexedDB === 'undefined') {
    memory.set(key, value)
    return
  }
  await run('readwrite', (s) => s.put(value, key))
}

export async function removeStored(key: string): Promise<void> {
  if (typeof indexedDB === 'undefined') {
    memory.delete(key)
    return
  }
  await run('readwrite', (s) => s.delete(key))
}

/** Sign-out: nothing of this person stays on the device. */
export async function clearStored(): Promise<void> {
  memory.clear()
  if (typeof indexedDB === 'undefined') return
  await run('readwrite', (s) => s.clear())
}
