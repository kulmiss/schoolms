import { get, post, put, del } from '@/lib/api'

export type BehaviourKind = 'merit' | 'incident'

export interface Category {
  id: string
  kind: BehaviourKind
  name: string
  active: boolean
}

export interface BehaviourRow {
  id: string
  kind: BehaviourKind
  category: string | null
  happened_on: string
  details: string | null
  category_id?: string
  student?: string
  student_id?: string
  staff_note?: string | null
  shared?: boolean
  tell_parents?: boolean
  told?: boolean
  by?: string | null
  can_change?: boolean
}

export interface RecordInput {
  category: string
  happened_on: string
  details: string
  staff_note: string
  shared: boolean
  tell_parents: boolean
}

export const behaviourApi = {
  options: () =>
    get<{
      sections: { id: string; name: string }[]
      categories: Category[]
      tell_parents: boolean
    }>('/behaviour/options'),
  students: (section: string) =>
    get<{ data: { id: string; name: string }[] }>(
      `/behaviour/sections/${section}/students`
    ),
  list: (page: number, kind: BehaviourKind | 'all') =>
    get<{ more: boolean; data: BehaviourRow[] }>(
      `/behaviour?page=${page}${kind === 'all' ? '' : `&kind=${kind}`}`
    ),
  add: (students: string[], r: RecordInput) =>
    post<{ count: number }>('/behaviour', { students, ...r }),
  save: (id: string, r: RecordInput) =>
    put<BehaviourRow>(`/behaviour/${id}`, r),
  remove: (id: string) => del<{ ok: boolean }>(`/behaviour/${id}`),
  portal: (student: string) =>
    get<{ data: BehaviourRow[] }>(`/behaviour/portal/${student}`),
  categories: () => get<{ data: Category[] }>('/behaviour/categories'),
  addCategory: (kind: BehaviourKind, name: string) =>
    post<Category>('/behaviour/categories', { kind, name }),
  saveCategory: (id: string, name: string, active: boolean) =>
    put<Category>(`/behaviour/categories/${id}`, { name, active }),
  settings: () => get<{ tell_parents: boolean }>('/behaviour/settings'),
  saveSettings: (tell: boolean) =>
    put<{ tell_parents: boolean }>('/behaviour/settings', {
      tell_parents: tell,
    }),
}
