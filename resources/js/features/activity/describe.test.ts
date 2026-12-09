import i18n from '@/i18n'
import { describe, expect, it } from 'vitest'
import {
  type ActivityRow,
  describeActivity,
  formatActivityValue,
} from './describe'

const t = i18n.t.bind(i18n)

const row = (action: string, label: string | null = 'North'): ActivityRow => ({
  id: 1,
  at: '2026-12-01T10:00:00Z',
  actor: null,
  action,
  subject: { type: action.split('.')[0] ?? '', id: 'x', label },
  changes: {},
  ip: null,
})

describe('activity sentences', () => {
  it('uses the general sentence for common events', () => {
    expect(describeActivity(row('branch.created'), t)).toBe(
      'Added branch “North”'
    )
    expect(describeActivity(row('role.archived', 'Librarian'), t)).toBe(
      'Moved role “Librarian” to the recycle bin'
    )
    expect(describeActivity(row('branch.deleted'), t)).toBe(
      'Deleted branch “North” forever'
    )
  })

  it('uses special sentences where they read better', () => {
    expect(describeActivity(row('membership.roles_changed', 'Halima'), t)).toBe(
      'Changed the roles of Halima'
    )
    expect(describeActivity(row('invitation.cancelled', 'Halima'), t)).toBe(
      'Cancelled the invitation for Halima'
    )
    expect(
      describeActivity(row('setting.changed', 'security.staff_idle_minutes'), t)
    ).toBe('Changed the setting “Sign staff out after inactivity”')
  })

  it('falls back to the raw action for unknown events', () => {
    expect(describeActivity(row('module.thing_done'), t)).toBe(
      'module.thing_done'
    )
  })

  it('shows values in words', () => {
    expect(formatActivityValue(null, t)).toBe('—')
    expect(formatActivityValue([], t)).toBe('—')
    expect(formatActivityValue(true, t)).toBe('Yes')
    expect(formatActivityValue(['a', 'b'], t)).toBe('a, b')
    expect(formatActivityValue(0, t)).toBe('0')
  })
})
