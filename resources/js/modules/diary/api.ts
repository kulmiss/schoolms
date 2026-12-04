import { del, get, post, put } from '@/lib/api'

export interface DiaryRow {
  id: string
  on_date: string
  subject: string | null
  lesson: string | null
  taught: string
  section?: string | null
  by?: string | null
  can_change?: boolean
}

export const diaryApi = {
  options: () =>
    get<{
      manages: boolean
      sections: {
        id: string
        name: string
        subjects: { id: string; name: string }[]
      }[]
    }>('/diary/options'),
  list: (page = 1) =>
    get<{ more: boolean; data: DiaryRow[] }>(`/diary?page=${page}`),
  write: (e: {
    lesson: string | null
    section: string | null
    subject: string | null
    on_date: string
    taught: string
  }) => post<{ id: string }>('/diary', e),
  change: (id: string, taught: string) =>
    put<{ ok: boolean }>(`/diary/${id}`, { taught }),
  remove: (id: string) => del<{ ok: boolean }>(`/diary/${id}`),
  visibility: () =>
    get<{ data: { id: string; name: string; visible: boolean }[] }>(
      '/diary/visibility'
    ),
  saveVisibility: (classes: string[]) =>
    put<{ data: { id: string; name: string; visible: boolean }[] }>(
      '/diary/visibility',
      { classes }
    ),
  portal: (student: string) =>
    get<{ shown: boolean; data: DiaryRow[] }>(`/diary/portal/${student}`),
}
