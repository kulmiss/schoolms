import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { applyTheme, storedTheme, ThemeContext, THEME_KEY, type ThemeChoice } from './theme-core';

/** Follows the device by default (brief); a person may pick light or dark. */
export function ThemeProvider({ children }: { children: ReactNode }) {
    const [theme, setThemeState] = useState<ThemeChoice>(storedTheme);

    useEffect(() => {
        applyTheme(theme);
        if (theme !== 'system') return;
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const listener = () => applyTheme('system');
        media.addEventListener('change', listener);
        return () => media.removeEventListener('change', listener);
    }, [theme]);

    const setTheme = useCallback((value: ThemeChoice) => {
        try {
            localStorage.setItem(THEME_KEY, value);
        } catch {
            // Storage can be blocked (private mode); the choice then lasts for this visit only.
        }
        setThemeState(value);
    }, []);

    return <ThemeContext.Provider value={{ theme, setTheme }}>{children}</ThemeContext.Provider>;
}
