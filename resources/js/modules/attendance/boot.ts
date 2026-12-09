import { lazy } from 'react'
import { registerSync } from '@/lib/background-sync'
import { addStudentTab } from '@/lib/extensions'
import { sendWaiting } from './outbox'
import { sendScans } from './scans'

// Attendance saved on the phone without internet is sent when it is back, from any page.
registerSync('attendance', sendWaiting)
registerSync('attendance.scans', sendScans)

// A tab on the student profile (loaded only when it is opened).
addStudentTab({
  key: 'attendance',
  label: 'attendance.student.tab',
  module: 'attendance',
  permission: 'attendance.view',
  component: lazy(() =>
    import('./student-tab').then((m) => ({ default: m.StudentAttendance }))
  ),
})
