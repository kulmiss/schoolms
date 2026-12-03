import {
  Award,
  BookOpen,
  Box,
  CalendarDays,
  ClipboardCheck,
  Clock,
  CreditCard,
  FileUp,
  GraduationCap,
  IdCard,
  Layers,
  ListChecks,
  Megaphone,
  MessagesSquare,
  NotebookPen,
  QrCode,
  ReceiptText,
  Settings,
  Sun,
  Users,
  UsersRound,
  Wallet,
} from 'lucide-react'

/** Icons that module.json files may name. Unknown names show a box. */
const ICONS: Record<string, React.ElementType> = {
  award: Award,
  book: BookOpen,
  box: Box,
  calendar: CalendarDays,
  card: CreditCard,
  check: ClipboardCheck,
  clock: Clock,
  import: FileUp,
  graduation: GraduationCap,
  homework: NotebookPen,
  id: IdCard,
  layers: Layers,
  megaphone: Megaphone,
  message: MessagesSquare,
  qr: QrCode,
  quiz: ListChecks,
  receipt: ReceiptText,
  settings: Settings,
  today: Sun,
  users: Users,
  family: UsersRound,
  wallet: Wallet,
}

export function moduleIcon(name: string): React.ElementType {
  return ICONS[name] ?? Box
}
