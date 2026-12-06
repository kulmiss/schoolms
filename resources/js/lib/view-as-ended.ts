import { type ApiError } from './api'
import { reloadTo } from './reload-to'

/**
 * "Log in as" ran out (60 minutes) or is no longer allowed (D162): back to Super Admin with
 * a fresh page, so nothing of the other person stays in memory. True when it handled it.
 */
export function leaveIfViewEnded(error: ApiError): boolean {
  if (error.code !== 'view_as_ended') return false
  reloadTo('/admin')
  return true
}
