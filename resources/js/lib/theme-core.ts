import { createContext, useContext } from 'react';

export type ThemeChoice = 'system' | 'light' | 'dark';

export const THEME_KEY = 'schoolms.theme';

export const ThemeContext = createContext<{ theme: ThemeChoice; setTheme: (t: ThemeChoice) => void }>({
    theme: 'system',
    setTheme: () => undefined,
});

export function storedTheme(): ThemeChoice {
    try {
        const value = localStorage.getItem(THEME_KEY);
        return value === 'light' || value === 'dark' ? value : 'system';
    } catch {
        return 'system';
    }
}

export function applyTheme(choice: ThemeChoice): void {
    const dark =
        choice === 'dark' || (choice === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
}

/** Applies the saved choice before React starts (no flash of the wrong theme). */
export function applyStoredTheme(): void {
    applyTheme(storedTheme());
}

export function useTheme() {
    return useContext(ThemeContext);
}
