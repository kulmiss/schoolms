import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get } from '@/lib/api'

export interface Term {
  id: string
  name: string
  starts_on: string
  ends_on: string
}

export interface Year extends Term {
  is_current: boolean
  archived: boolean
  terms: Term[]
}

export interface SectionRow {
  id: string
  name: string
  branch: { id: string; name: string } | null
  capacity: number | null
  class_teacher: { id: string; name: string } | null
}

export interface ClassSubjectRow {
  subject: string
  name: string
  code: string
  is_elective: boolean
  periods_per_week: number | null
}

export interface ClassRow {
  id: string
  name: string
  level: string
  sort: number
  sections: SectionRow[]
  subjects: ClassSubjectRow[]
}

export interface Subject {
  id: string
  name: string
  code: string
}

export const useYears = () =>
  useQuery({
    queryKey: ['academic', 'years'],
    queryFn: () => get<{ data: Year[] }>('/academic/years'),
  })

export const useClasses = () =>
  useQuery({
    queryKey: ['academic', 'classes'],
    queryFn: () => get<{ data: ClassRow[] }>('/academic/classes'),
  })

export const useSubjects = () =>
  useQuery({
    queryKey: ['academic', 'subjects'],
    queryFn: () => get<{ data: Subject[] }>('/academic/subjects'),
  })

/** Runs a change, shows the result, and reloads academic data. */
export function useAcademicAction() {
  const { t } = useTranslation()
  const client = useQueryClient()
  return async (action: () => Promise<unknown>, done?: string) => {
    try {
      await action()
      toast.success(done ?? t('app.saved'))
      await client.invalidateQueries({ queryKey: ['academic'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }
}

/** For dialogs: save, then reload; errors are shown by the dialog. */
export function useAcademicSave() {
  const client = useQueryClient()
  return async (action: () => Promise<unknown>) => {
    await action()
    await client.invalidateQueries({ queryKey: ['academic'] })
  }
}
