import { get, post, put } from '@/lib/api'

export interface Info {
  parent: boolean
  office: boolean
  teacher: boolean
  view_all: boolean
  teachers_on: boolean
  hours: { days: number[]; from: string; to: string; open_now: boolean }
}

export interface ConversationSummary {
  id: string
  subject: string
  parent: string
  school_side: string
  to_office: boolean
  student: string | null
  last_message_at: string
  mine: boolean
  can_reply: boolean
}

export interface Conversation extends ConversationSummary {
  messages: {
    id: number
    from: string
    mine: boolean
    body: string
    at: string
  }[]
}

export interface Contacts {
  children: { id: string; name: string }[]
  teachers: { id: string; name: string; children: string[] }[]
  parents: { id: string; name: string; children: string[] }[]
}

export interface Settings {
  parent_teacher: boolean
  days: number[]
  from: string
  to: string
}

export interface Start {
  to: 'office' | 'teacher' | 'parent'
  id: string | null
  student: string | null
  subject: string
  body: string
}

export const messagesApi = {
  info: () => get<Info>('/messages/info'),
  list: (page: number, all: boolean) =>
    get<{ more: boolean; data: (ConversationSummary & { unread: boolean })[] }>(
      `/messages?page=${page}${all ? '&all=1' : ''}`
    ),
  show: (id: string) => get<Conversation>(`/messages/${id}`),
  reply: (id: string, body: string) =>
    post<Conversation>(`/messages/${id}/reply`, { body }),
  start: (data: Start) => post<{ id: string }>('/messages', data),
  contacts: (q = '') =>
    get<Contacts>(
      `/messages/contacts${q === '' ? '' : `?q=${encodeURIComponent(q)}`}`
    ),
  settings: () => get<Settings>('/messages/settings'),
  saveSettings: (s: Settings) => put<Settings>('/messages/settings', s),
}
