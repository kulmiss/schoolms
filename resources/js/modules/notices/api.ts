import { downloadFile, get, post, put, del, upload } from '@/lib/api'

export type TargetKind =
  'school' | 'class' | 'section' | 'group' | 'parent' | 'staff'

export interface Target {
  kind: TargetKind
  id: string | null
}

export interface NoticeSummary {
  id: string
  title: string
  excerpt: string
  sent_at: string
  from: string | null
  has_file: boolean
}

export interface Inbox {
  unread: number
  more: boolean
  data: (NoticeSummary & { read: boolean })[]
}

export interface SentList {
  all: boolean
  more: boolean
  data: (NoticeSummary & { recipients: number; read: number; to: string[] })[]
}

export interface NoticeDetail extends NoticeSummary {
  body: string
  file_name: string | null
  to: string[]
  manage: boolean
  stats: { recipients: number; read: number; reminded_at: string | null } | null
}

export interface Reader {
  name: string
  as: 'parent' | 'student' | 'staff'
  read_at: string | null
}

export interface Options {
  all: boolean
  classes: {
    id: string
    name: string
    sections: { id: string; name: string }[]
  }[]
  groups: { id: string; name: string }[]
}

export interface ParentHit {
  id: string
  name: string
  children: string[]
}

export interface Group {
  id: string
  name: string
  students: number
  staff: number
}

export interface GroupDetail {
  id: string
  name: string
  students: { id: string; name: string; number: string }[]
  staff: { id: string; name: string }[]
}

export interface NewNotice {
  title: string
  body: string
  to_parents: boolean
  to_students: boolean
  to_staff: boolean
  targets: Target[]
  file: File | null
}

function noticeForm(n: NewNotice): FormData {
  const form = new FormData()
  form.append('title', n.title)
  form.append('body', n.body)
  form.append('to_parents', n.to_parents ? '1' : '0')
  form.append('to_students', n.to_students ? '1' : '0')
  form.append('to_staff', n.to_staff ? '1' : '0')
  n.targets.forEach((target, i) => {
    form.append(`targets[${i}][kind]`, target.kind)
    if (target.id !== null) form.append(`targets[${i}][id]`, target.id)
  })
  if (n.file) form.append('file', n.file)
  return form
}

export const noticesApi = {
  inbox: (page = 1) => get<Inbox>(`/notices?page=${page}`),
  sent: (page = 1) => get<SentList>(`/notices/sent?page=${page}`),
  show: (id: string) => get<NoticeDetail>(`/notices/${id}`),
  readers: (id: string) => get<{ data: Reader[] }>(`/notices/${id}/readers`),
  remind: (id: string) => post<{ sent: number }>(`/notices/${id}/remind`),
  file: (id: string, name: string) => downloadFile(`/notices/${id}/file`, name),
  options: () => get<Options>('/notices/options'),
  parents: (q: string) =>
    get<{ data: ParentHit[] }>(`/notices/parents?q=${encodeURIComponent(q)}`),
  send: (n: NewNotice) =>
    upload<{ id: string; recipients: number }>('/notices', noticeForm(n)),
  groups: () => get<{ data: Group[] }>('/notices/groups'),
  group: (id: string) => get<GroupDetail>(`/notices/groups/${id}`),
  addGroup: (name: string) => post<Group>('/notices/groups', { name }),
  renameGroup: (id: string, name: string) =>
    put<{ id: string; name: string }>(`/notices/groups/${id}`, { name }),
  removeGroup: (id: string) => del<{ ok: boolean }>(`/notices/groups/${id}`),
  groupPeople: (q: string) =>
    get<Pick<GroupDetail, 'students' | 'staff'>>(
      `/notices/groups/people?q=${encodeURIComponent(q)}`
    ),
  setMembers: (id: string, students: string[], staff: string[]) =>
    put<GroupDetail>(`/notices/groups/${id}/members`, { students, staff }),
}
