import { del, get, post, put } from '@/lib/api'

export type ChannelKey = 'app' | 'push' | 'email' | 'sms' | 'whatsapp'

export interface NotificationItem {
  id: string
  type: string
  title: string
  body: string
  url: string | null
  read: boolean
  at: string | null
}

export interface NotificationList {
  unread: number
  page: number
  more: boolean
  data: NotificationItem[]
}

export interface PreferenceTable {
  /** Channels the school has on (always with the app). */
  school_channels: ChannelKey[]
  /** The server's public push key ('' = push not set up on the server). */
  push_key: string
  data: {
    type: string
    /** A text key the screen translates. */
    label: string
    channels: Partial<Record<ChannelKey, boolean>>
  }[]
}

export interface SchoolNotifications {
  channels: Record<'push' | 'email' | 'sms' | 'whatsapp', boolean>
  credits: number
  credit_lines: {
    kind: 'added' | 'used' | 'returned'
    change: number
    note: string | null
    at: string | null
  }[]
  provider: {
    account_sid: string
    sms_from: string | null
    whatsapp_from: string | null
  } | null
  can_edit_provider: boolean
  last_week: { channel: string; status: string; count: number }[]
}

export const notificationsApi = {
  list: (page = 1) => get<NotificationList>(`/notifications?page=${page}`),
  unread: () => get<{ unread: number }>('/notifications/unread'),
  read: (id: string) => post(`/notifications/${id}/read`),
  readAll: () => post('/notifications/read-all'),
  preferences: () => get<PreferenceTable>('/notifications/preferences'),
  setPreference: (type: string, channel: ChannelKey, enabled: boolean) =>
    put('/notifications/preferences', { type, channel, enabled }),
  subscribe: (body: {
    endpoint: string
    keys: { p256dh: string; auth: string }
  }) => post('/notifications/push', body),
  unsubscribe: (endpoint: string) => del('/notifications/push', { endpoint }),
  school: () => get<SchoolNotifications>('/notifications/school'),
  saveSchool: (channels: SchoolNotifications['channels']) =>
    put<SchoolNotifications>('/notifications/school', channels),
  saveProvider: (body: {
    account_sid: string
    auth_token: string
    sms_from: string
    whatsapp_from: string
  }) => put<SchoolNotifications>('/notifications/school/provider', body),
  removeProvider: () =>
    del<SchoolNotifications>('/notifications/school/provider'),
}
