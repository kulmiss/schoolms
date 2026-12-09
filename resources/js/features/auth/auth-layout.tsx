import { Logo } from '@/assets/logo'

type AuthLayoutProps = {
  children: React.ReactNode
}

/** shadcn-admin auth layout with the SchoolMS logo. */
export function AuthLayout({ children }: AuthLayoutProps) {
  return (
    <div className='container grid min-h-svh max-w-none items-center justify-center'>
      <div className='mx-auto flex w-full max-w-sm flex-col justify-center space-y-2 py-8 sm:p-8'>
        <div className='mb-4 flex items-center justify-center gap-2'>
          <Logo className='size-8' />
          <span className='text-xl font-semibold tracking-tight'>
            School<span className='text-primary'>MS</span>
          </span>
        </div>
        {children}
      </div>
    </div>
  )
}
