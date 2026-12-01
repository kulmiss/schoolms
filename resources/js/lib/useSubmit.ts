import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ApiError } from './api';

/** Runs a form action and keeps its field errors and general error message. */
export function useSubmit<T>(action: () => Promise<T>) {
    const { t } = useTranslation();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

    async function run(): Promise<T | undefined> {
        setBusy(true);
        setError(null);
        setFieldErrors({});
        try {
            return await action();
        } catch (e) {
            if (e instanceof ApiError) {
                setFieldErrors(e.errors);
                setError(Object.keys(e.errors).length > 0 ? null : e.message);
            } else {
                setError(t('app.error'));
            }
            return undefined;
        } finally {
            setBusy(false);
        }
    }

    return { busy, error, fieldErrors, field: (name: string) => fieldErrors[name]?.[0], run };
}
