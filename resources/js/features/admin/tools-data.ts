export interface MaintenanceState {
  message: string
  until: string | null
}

/** "Keep the data" choices when a school is closed (D170). */
export const KEEP_DAYS = [30, 90, 180, 365] as const

/** "forever" = keep the data (no deletion day). */
export function keepDaysValue(value: string): number | null {
  return value === 'forever' ? null : Number(value)
}
