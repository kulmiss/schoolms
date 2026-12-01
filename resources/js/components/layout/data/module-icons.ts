import {
  BookOpen,
  Box,
  CalendarDays,
  Clock,
  FileUp,
  GraduationCap,
  IdCard,
  Layers,
  Settings,
  Users,
  UsersRound,
} from 'lucide-react'

/** Icons that module.json files may name. Unknown names show a box. */
const ICONS: Record<string, React.ElementType> = {
  book: BookOpen,
  box: Box,
  calendar: CalendarDays,
  clock: Clock,
  import: FileUp,
  graduation: GraduationCap,
  id: IdCard,
  layers: Layers,
  settings: Settings,
  users: Users,
  family: UsersRound,
}

export function moduleIcon(name: string): React.ElementType {
  return ICONS[name] ?? Box
}
