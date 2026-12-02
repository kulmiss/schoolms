/**
 * Small JSON client for /api/v1 (Sanctum cookie sign-in, CSRF, chosen school).
 */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly errors: Record<string, string[]> = {},
    public readonly code: string | null = null,
    /** The whole error body, for extra details (for example possible duplicates). */
    public readonly body: unknown = null
  ) {
    super(message)
  }

  firstError(field: string): string | undefined {
    return this.errors[field]?.[0]
  }
}

/** The server could not be reached (no internet, or the server is down). */
export class NetworkError extends Error {
  constructor() {
    super('No connection')
  }
}

type Listener = (error: ApiError) => void

let schoolId: string | null = null
let csrfReady = false
const listeners = new Set<Listener>()

export function setSchool(id: string | null): void {
  schoolId = id
}

/** Called for every API error (used to react to "signed out" or "2-step required"). */
export function onApiError(listener: Listener): () => void {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

function readCookie(name: string): string | null {
  const match = document.cookie
    .split('; ')
    .find((row) => row.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : null
}

async function ensureCsrf(): Promise<void> {
  if (csrfReady && readCookie('XSRF-TOKEN')) {
    return
  }
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
  csrfReady = true
}

export async function api<T>(
  method: string,
  path: string,
  body?: unknown
): Promise<T> {
  if (method !== 'GET') {
    await ensureCsrf().catch(() => {
      throw new NetworkError()
    })
  }

  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  const xsrf = readCookie('XSRF-TOKEN')

  if (xsrf) headers['X-XSRF-TOKEN'] = xsrf
  if (schoolId) headers['X-School'] = schoolId
  // Files go as a form (the browser sets the type); everything else as JSON.
  const isForm = body instanceof FormData
  if (body !== undefined && !isForm)
    headers['Content-Type'] = 'application/json'

  let response: Response
  try {
    response = await fetch(`/api/v1${path}`, {
      method,
      headers,
      credentials: 'same-origin',
      body:
        body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    })
  } catch {
    throw new NetworkError()
  }

  const data: unknown =
    response.status === 204 ? null : await response.json().catch(() => null)

  if (!response.ok) {
    const payload = (data ?? {}) as {
      message?: string
      errors?: Record<string, string[]>
      code?: string
    }
    const error = new ApiError(
      response.status,
      payload.message ?? response.statusText,
      payload.errors ?? {},
      payload.code ?? null,
      data
    )
    if (response.status === 419) csrfReady = false
    listeners.forEach((listener) => listener(error))
    throw error
  }

  return data as T
}

export const get = <T>(path: string) => api<T>('GET', path)
export const post = <T>(path: string, body?: unknown) =>
  api<T>('POST', path, body ?? {})
export const patch = <T>(path: string, body?: unknown) =>
  api<T>('PATCH', path, body ?? {})
export const put = <T>(path: string, body?: unknown) =>
  api<T>('PUT', path, body ?? {})
export const del = <T>(path: string, body?: unknown) =>
  api<T>('DELETE', path, body)

/** Sends files (a form with one or more files). */
export const upload = <T>(path: string, form: FormData) =>
  api<T>('POST', path, form)

/**
 * Reads a private file (photo or document). Files have no public address:
 * they are read with the person's session and school, like any other API call.
 */
export async function getBlob(path: string): Promise<Blob> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  if (schoolId) headers['X-School'] = schoolId
  const response = await fetch(`/api/v1${path}`, {
    headers,
    credentials: 'same-origin',
  })
  if (!response.ok) {
    // Errors still come as JSON (for example "signed out"), so the app reacts the same way.
    const payload = (await response.json().catch(() => ({}))) as {
      message?: string
      code?: string
    }
    const error = new ApiError(
      response.status,
      payload.message ?? response.statusText,
      {},
      payload.code ?? null,
      payload
    )
    listeners.forEach((listener) => listener(error))
    throw error
  }
  return response.blob()
}

/** Saves a private file on the device under a given name. */
export async function downloadFile(path: string, name: string): Promise<void> {
  const blob = await getBlob(path)
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = name
  document.body.appendChild(link)
  link.click()
  link.remove()
  // Give the browser a moment to start the download before freeing the memory.
  setTimeout(() => URL.revokeObjectURL(url), 10_000)
}
