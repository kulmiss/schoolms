import { registerSync } from '@/lib/background-sync'
import { sendWaitingMarks } from './outbox'

// Marks saved on the phone without internet are sent when it is back, from any page.
registerSync('exams.marks', sendWaitingMarks)
