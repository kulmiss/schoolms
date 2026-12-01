export function LogoMark({ className = 'size-9' }: { className?: string }) {
    return (
        <svg viewBox="0 0 64 64" className={className} aria-hidden="true">
            <rect width="64" height="64" rx="16" fill="#4F46E5" />
            <path d="M32 47c-5-4-12-5.5-19-5V21c7-.5 14 1 19 5z" fill="#fff" opacity=".92" />
            <path d="M32 47c5-4 12-5.5 19-5V21c-7-.5-14 1-19 5z" fill="#fff" />
            <path d="M32 26V15" stroke="#FBBF24" strokeWidth="3" strokeLinecap="round" />
            <path d="M32 18c0-5 4-8 9-8 0 5-4 8-9 8z" fill="#FBBF24" />
            <path d="M32 21c0-4-3-6.5-7-6.5 0 4 3 6.5 7 6.5z" fill="#FCD34D" />
        </svg>
    );
}

export function Logo() {
    return (
        <span className="inline-flex items-center gap-2 text-lg font-bold tracking-tight">
            <LogoMark className="size-8" />
            <span>
                School<span className="text-primary">MS</span>
            </span>
        </span>
    );
}
