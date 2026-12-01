import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export function Input({ className, ...props }: ComponentProps<'input'>) {
    return (
        <input
            className={cn(
                'flex h-10 w-full rounded-md border border-input bg-card px-3 text-base sm:text-sm placeholder:text-muted-foreground disabled:opacity-50 aria-[invalid=true]:border-destructive',
                className,
            )}
            {...props}
        />
    );
}
