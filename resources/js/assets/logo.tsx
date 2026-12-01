import { type SVGProps } from 'react'
import { cn } from '@/lib/utils'

/** SchoolMS mark: open book + sprout. */
export function Logo({ className, ...props }: SVGProps<SVGSVGElement>) {
  return (
    <svg
      viewBox='0 0 64 64'
      aria-hidden='true'
      className={cn('size-6', className)}
      {...props}
    >
      <rect width='64' height='64' rx='16' fill='#4F46E5' />
      <path
        d='M32 47c-5-4-12-5.5-19-5V21c7-.5 14 1 19 5z'
        fill='#fff'
        opacity='.92'
      />
      <path d='M32 47c5-4 12-5.5 19-5V21c-7-.5-14 1-19 5z' fill='#fff' />
      <path
        d='M32 26V15'
        stroke='#FBBF24'
        strokeWidth='3'
        strokeLinecap='round'
      />
      <path d='M32 18c0-5 4-8 9-8 0 5-4 8-9 8z' fill='#FBBF24' />
      <path d='M32 21c0-4-3-6.5-7-6.5 0 4 3 6.5 7 6.5z' fill='#FCD34D' />
    </svg>
  )
}
