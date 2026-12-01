import { DropdownMenu as Menu } from 'radix-ui';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export const DropdownMenu = Menu.Root;
export const DropdownMenuTrigger = Menu.Trigger;
export const DropdownMenuLabel = Menu.Label;

export function DropdownMenuContent({ className, ...props }: ComponentProps<typeof Menu.Content>) {
    return (
        <Menu.Portal>
            <Menu.Content
                sideOffset={6}
                className={cn('z-50 min-w-48 rounded-lg border bg-card p-1 text-card-foreground shadow-md', className)}
                {...props}
            />
        </Menu.Portal>
    );
}

export function DropdownMenuItem({ className, ...props }: ComponentProps<typeof Menu.Item>) {
    return (
        <Menu.Item
            className={cn(
                'flex cursor-pointer select-none items-center gap-2 rounded-md px-2 py-2 text-sm outline-none data-[highlighted]:bg-muted [&_svg]:size-4',
                className,
            )}
            {...props}
        />
    );
}

export function DropdownMenuSeparator() {
    return <Menu.Separator className="my-1 h-px bg-border" />;
}
