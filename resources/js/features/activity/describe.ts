import { type TFunction } from 'i18next'

export interface ActivityChange {
  old?: unknown
  new?: unknown
  masked?: boolean
}

export interface ActivityRow {
  id: number
  at: string
  actor: { name: string } | null
  action: string
  subject: { type: string; id: string | null; label: string | null } | null
  changes: Record<string, ActivityChange>
  ip: string | null
}

/** One plain sentence for a log row, for example: Added branch “North”. */
export function describeActivity(row: ActivityRow, t: TFunction): string {
  const dot = row.action.indexOf('.')
  const type = dot === -1 ? row.action : row.action.slice(0, dot)
  const event = dot === -1 ? '' : row.action.slice(dot + 1)
  const raw = row.subject?.label ?? ''
  const label =
    type === 'setting' && raw !== ''
      ? t(`activity.settingNames.${raw}`, { defaultValue: raw })
      : raw

  return t([`activity.actions.${type}.${event}`, `activity.events.${event}`], {
    thing: t(`activity.things.${type}`, { defaultValue: type }),
    label,
    defaultValue: row.action,
  })
}

/** A value from the log in words: lists joined, yes / no, a dash for empty. */
export function formatActivityValue(value: unknown, t: TFunction): string {
  if (value === null || value === undefined || value === '') {
    return t('activity.empty_value')
  }
  if (typeof value === 'boolean') {
    return value ? t('activity.yes') : t('activity.no')
  }
  if (Array.isArray(value)) {
    return value.length === 0
      ? t('activity.empty_value')
      : value.map((v) => formatActivityValue(v, t)).join(', ')
  }
  if (typeof value === 'object') {
    return JSON.stringify(value)
  }
  return String(value)
}
