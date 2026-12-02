import { registerSync } from '@/lib/background-sync'
import { sendWaiting } from './outbox'

// Attendance saved on the phone without internet is sent when it is back, from any page.
registerSync('attendance', sendWaiting)
