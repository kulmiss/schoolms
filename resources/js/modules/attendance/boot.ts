import { registerSync } from '@/lib/background-sync'
import { sendWaiting } from './outbox'
import { sendScans } from './scans'

// Attendance saved on the phone without internet is sent when it is back, from any page.
registerSync('attendance', sendWaiting)
registerSync('attendance.scans', sendScans)
