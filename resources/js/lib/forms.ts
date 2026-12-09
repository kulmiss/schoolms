import type { FieldValues, Path, UseFormReturn } from 'react-hook-form'
import i18n from '@/i18n'
import { toast } from 'sonner'
import { ApiError } from './api'

/**
 * Shows server validation errors under the matching form fields.
 * Other errors become a toast. Returns true when the error was handled.
 */
export function showServerErrors<T extends FieldValues>(
  form: UseFormReturn<T>,
  error: unknown
): void {
  if (error instanceof ApiError) {
    const fields = Object.entries(error.errors)
    if (fields.length > 0) {
      for (const [name, messages] of fields) {
        form.setError(name as Path<T>, { message: messages[0] })
      }
      return
    }
    form.setError('root', { message: error.message })
    toast.error(error.message)
    return
  }
  toast.error(i18n.t('app.error'))
}
