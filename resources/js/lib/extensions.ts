import { type ComponentType } from 'react'
import { canDo, moduleOn } from './session'
import type { Me } from './types'

/**
 * Places where a module can add to another module's page without changing it, for
 * example a tab on the student profile. Modules register in their boot.ts.
 */
export interface ProfileTab {
  key: string
  /** Screen text key of the tab name. */
  label: string
  /** Shown only while this module (or "module.feature") is ON and the person has the right. */
  module: string
  permission: string
  component: ComponentType<{ id: string }>
}

const studentTabs: ProfileTab[] = []

export function addStudentTab(tab: ProfileTab): void {
  if (!studentTabs.some((t) => t.key === tab.key)) studentTabs.push(tab)
}

/** The extra student profile tabs this person may see. */
export function studentTabsFor(me: Me | null): ProfileTab[] {
  return studentTabs.filter(
    (t) => moduleOn(me, t.module) && canDo(me, t.permission)
  )
}
