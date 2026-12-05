import { del, downloadFile, get, put, upload } from '@/lib/api'

export interface HomeworkItem {
  id: string
  title: string
  details: string | null
  subject: string | null
  section: string | null
  set_on: string
  due_on: string
  has_file: boolean
  file_name: string | null
  by: string | null
  can_delete: boolean
}

export interface SectionOption {
  id: string
  name: string
  subjects: { id: string; name: string }[]
}

export interface NewHomework {
  sections: string[]
  subject: string | null
  title: string
  details: string
  due_on: string
  file: File | null
}

function homeworkForm(h: NewHomework): FormData {
  const form = new FormData()
  h.sections.forEach((s) => form.append('sections[]', s))
  if (h.subject) form.append('subject', h.subject)
  form.append('title', h.title)
  form.append('details', h.details)
  form.append('due_on', h.due_on)
  if (h.file) form.append('file', h.file)
  return form
}

export const homeworkApi = {
  list: (page = 1) =>
    get<{ more: boolean; data: HomeworkItem[] }>(`/homework?page=${page}`),
  options: () => get<{ sections: SectionOption[] }>('/homework/options'),
  post: (h: NewHomework) =>
    upload<{ count: number }>('/homework', homeworkForm(h)),
  remove: (id: string) => del<{ ok: boolean }>(`/homework/${id}`),
  file: (id: string, name: string) =>
    downloadFile(`/homework/${id}/file`, name),
  portal: (student: string) =>
    get<{ data: HomeworkItem[] }>(`/homework/portal/${student}`),
  settings: () => get<{ reminder_hour: number }>('/homework/settings'),
  saveSettings: (hour: number) =>
    put<{ reminder_hour: number }>('/homework/settings', {
      reminder_hour: hour,
    }),
}
