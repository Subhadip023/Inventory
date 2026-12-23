import { useEffect } from 'react';

const systemDark = () => window.matchMedia('(prefers-color-scheme: dark)');

/** Whether a saved theme ('light', 'dark' or 'system') is dark on this device now. */
export const isDark = (theme) => theme === 'dark' || (theme === 'system' && systemDark().matches);

export const applyTheme = (theme) => document.documentElement.classList.toggle('dark', isDark(theme));

/** Keeps every page on the saved theme. app.blade.php sets it before the first paint. */
export function ThemeSync({ theme }) {
    useEffect(() => {
        const apply = () => applyTheme(theme);
        apply();
        if (theme !== 'system') return;

        // Follow the device when it switches, e.g. in the evening.
        const media = systemDark();
        media.addEventListener('change', apply);
        return () => media.removeEventListener('change', apply);
    }, [theme]);

    return null;
}
