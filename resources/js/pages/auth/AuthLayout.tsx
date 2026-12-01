import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { Card, CardContent, CardDescription, CardHeader } from '@/components/ui/card';
import { Logo } from '@/components/layout/Logo';

export function AuthLayout({
    title,
    description,
    children,
    footer,
}: {
    title: string;
    description?: string;
    children: ReactNode;
    footer?: ReactNode;
}) {
    return (
        <main className="flex min-h-dvh flex-col items-center justify-center gap-6 bg-muted/40 px-4 py-10">
            <Link to="/" aria-label="SchoolMS">
                <Logo />
            </Link>
            <Card className="w-full max-w-md">
                <CardHeader>
                    <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    {description ? <CardDescription>{description}</CardDescription> : null}
                </CardHeader>
                <CardContent>{children}</CardContent>
            </Card>
            {footer ? <div className="text-sm text-muted-foreground">{footer}</div> : null}
        </main>
    );
}

export function FormError({ message }: { message: string | null }) {
    return message ? (
        <p role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">
            {message}
        </p>
    ) : null;
}
