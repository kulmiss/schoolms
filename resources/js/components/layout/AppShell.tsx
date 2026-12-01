import {
    Building2,
    Home,
    KeyRound,
    LogOut,
    Menu,
    Monitor,
    Moon,
    Search,
    Settings,
    ShieldCheck,
    Sun,
    Users,
    X,
} from 'lucide-react';
import { lazy, Suspense, useEffect, useState, type ComponentType } from 'react';
import { useTranslation } from 'react-i18next';
import { NavLink, Outlet, useNavigate } from 'react-router';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSession } from '@/lib/session-core';
import { useTheme, type ThemeChoice } from '@/lib/theme-core';
import { cn } from '@/lib/utils';
import { InstallPrompt } from './InstallPrompt';
import { Logo } from './Logo';

const SearchPalette = lazy(() => import('./SearchPalette').then((m) => ({ default: m.SearchPalette })));

interface NavItem {
    to: string;
    label: string;
    icon: ComponentType<{ className?: string }>;
    permission?: string;
}

const NAV: NavItem[] = [
    { to: '/', label: 'nav.home', icon: Home },
    { to: '/members', label: 'nav.members', icon: Users, permission: 'members.view' },
    { to: '/settings/roles', label: 'nav.roles', icon: KeyRound, permission: 'roles.manage' },
    { to: '/settings/branches', label: 'nav.branches', icon: Building2, permission: 'branches.manage' },
    { to: '/settings/school', label: 'nav.settings', icon: Settings, permission: 'school.settings.manage' },
    { to: '/account/security', label: 'nav.security', icon: ShieldCheck },
];

function Navigation({ onNavigate }: { onNavigate?: () => void }) {
    const { t } = useTranslation();
    const { can } = useSession();

    return (
        <nav aria-label={t('nav.menu')} className="grid gap-1">
            {NAV.filter((item) => !item.permission || can(item.permission)).map((item) => (
                <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.to === '/'}
                    onClick={onNavigate}
                    className={({ isActive }) =>
                        cn(
                            'flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium hover:bg-muted',
                            isActive && 'bg-primary/10 text-primary',
                        )
                    }
                >
                    <item.icon className="size-4" />
                    {t(item.label)}
                </NavLink>
            ))}
        </nav>
    );
}

const THEMES: { value: ThemeChoice; icon: ComponentType<{ className?: string }> }[] = [
    { value: 'system', icon: Monitor },
    { value: 'light', icon: Sun },
    { value: 'dark', icon: Moon },
];

export function AppShell() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { me, chooseSchool, signOut } = useSession();
    const { theme, setTheme } = useTheme();
    const [menuOpen, setMenuOpen] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [searchLoaded, setSearchLoaded] = useState(false);

    // Ctrl+K / Cmd+K opens search (the search code loads on first use).
    useEffect(() => {
        function onKey(event: KeyboardEvent) {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                setSearchLoaded(true);
                setSearchOpen((open) => !open);
            }
        }
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);
    const school = me?.schools.find((s) => s.id === me.current_school);

    return (
        <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
            <a
                href="#main"
                className="sr-only focus:not-sr-only focus:absolute focus:start-2 focus:top-2 focus:z-50 focus:rounded focus:bg-card focus:p-2"
            >
                {t('nav.skip')}
            </a>
            <aside className="hidden border-e bg-card lg:flex lg:flex-col lg:gap-6 lg:p-4">
                <Logo />
                <Navigation />
            </aside>

            {menuOpen ? (
                <div
                    className="fixed inset-0 z-40 lg:hidden"
                    role="dialog"
                    aria-modal="true"
                    aria-label={t('nav.menu')}
                >
                    <button
                        type="button"
                        className="absolute inset-0 bg-black/40"
                        aria-label={t('app.close')}
                        onClick={() => setMenuOpen(false)}
                    />
                    <div className="absolute inset-y-0 start-0 flex w-72 flex-col gap-6 bg-card p-4 shadow-xl">
                        <div className="flex items-center justify-between">
                            <Logo />
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label={t('app.close')}
                                onClick={() => setMenuOpen(false)}
                            >
                                <X />
                            </Button>
                        </div>
                        <Navigation onNavigate={() => setMenuOpen(false)} />
                    </div>
                </div>
            ) : null}

            <div className="flex min-w-0 flex-col">
                <header className="sticky top-0 z-30 flex h-14 items-center gap-2 border-b bg-card/90 px-3 backdrop-blur lg:px-6">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="lg:hidden"
                        aria-label={t('nav.menu')}
                        onClick={() => setMenuOpen(true)}
                    >
                        <Menu />
                    </Button>
                    <div className="min-w-0 flex-1 truncate text-sm font-semibold">{school?.name}</div>
                    <Button
                        variant="outline"
                        size="sm"
                        className="gap-2 text-muted-foreground"
                        onClick={() => setSearchOpen(true)}
                    >
                        <Search />
                        <span className="hidden sm:inline">{t('nav.search')}</span>
                        <kbd className="hidden rounded border px-1 text-[10px] sm:inline">{t('search.hint')}</kbd>
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon" aria-label={me?.user.name}>
                                <span className="grid size-8 place-items-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                                    {(me?.user.name ?? '?').slice(0, 1).toUpperCase()}
                                </span>
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuLabel className="px-2 py-1.5 text-sm font-semibold">
                                {me?.user.name}
                            </DropdownMenuLabel>
                            {(me?.schools.length ?? 0) > 1 ? (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuLabel className="px-2 py-1 text-xs text-muted-foreground">
                                        {t('school.switch')}
                                    </DropdownMenuLabel>
                                    {me?.schools.map((s) => (
                                        <DropdownMenuItem
                                            key={s.id}
                                            onSelect={() => void chooseSchool(s.id).then(() => navigate('/'))}
                                            className={cn(s.id === me.current_school && 'font-semibold')}
                                        >
                                            {s.name}
                                        </DropdownMenuItem>
                                    ))}
                                </>
                            ) : null}
                            <DropdownMenuSeparator />
                            <DropdownMenuLabel className="px-2 py-1 text-xs text-muted-foreground">
                                {t('nav.theme')}
                            </DropdownMenuLabel>
                            {THEMES.map((option) => (
                                <DropdownMenuItem
                                    key={option.value}
                                    onSelect={() => setTheme(option.value)}
                                    className={cn(theme === option.value && 'font-semibold')}
                                >
                                    <option.icon />
                                    {t(`nav.${option.value}`)}
                                </DropdownMenuItem>
                            ))}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem onSelect={() => void signOut().then(() => navigate('/login'))}>
                                <LogOut />
                                {t('auth.signOut')}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </header>
                <main id="main" className="mx-auto w-full max-w-6xl flex-1 p-4 lg:p-8">
                    <Outlet />
                </main>
            </div>
            {searchLoaded ? (
                <Suspense fallback={null}>
                    <SearchPalette open={searchOpen} onOpenChange={setSearchOpen} />
                </Suspense>
            ) : null}
            <InstallPrompt />
        </div>
    );
}
