import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';

interface InstallEvent extends Event {
    prompt: () => Promise<void>;
}

const DISMISSED = 'schoolms.install.dismissed';

/** Offers "Install SchoolMS" once, on browsers that support it (Chrome, Edge, Samsung Internet). */
export function InstallPrompt() {
    const { t } = useTranslation();
    const [event, setEvent] = useState<InstallEvent | null>(null);

    useEffect(() => {
        function onPrompt(e: Event) {
            e.preventDefault();
            try {
                if (localStorage.getItem(DISMISSED)) return;
            } catch {
                // Storage blocked: still offer it.
            }
            setEvent(e as InstallEvent);
        }
        window.addEventListener('beforeinstallprompt', onPrompt);
        return () => window.removeEventListener('beforeinstallprompt', onPrompt);
    }, []);

    if (!event) return null;

    function dismiss() {
        try {
            localStorage.setItem(DISMISSED, '1');
        } catch {
            // ignore
        }
        setEvent(null);
    }

    return (
        <div
            role="region"
            aria-label={t('pwa.install')}
            className="fixed inset-x-3 bottom-3 z-40 flex items-center gap-3 rounded-xl border bg-card p-3 shadow-lg sm:start-auto sm:end-6 sm:w-96"
        >
            <p className="flex-1 text-sm">{t('pwa.install')}</p>
            <Button size="sm" variant="ghost" onClick={dismiss}>
                {t('pwa.later')}
            </Button>
            <Button
                size="sm"
                onClick={() => {
                    void event.prompt().finally(dismiss);
                }}
            >
                {t('pwa.installCta')}
            </Button>
        </div>
    );
}
