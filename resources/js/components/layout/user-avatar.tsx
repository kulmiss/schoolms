import { getDisplayNameInitials } from '@/lib/utils'
import { Avatar, AvatarFallback } from '@/components/ui/avatar'

export function UserAvatar({
  name,
  className,
}: {
  name: string
  className?: string
}) {
  return (
    <Avatar className={className ?? 'h-8 w-8 rounded-lg'}>
      <AvatarFallback className='rounded-lg'>
        {getDisplayNameInitials(name)}
      </AvatarFallback>
    </Avatar>
  )
}
