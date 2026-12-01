import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { Button } from '@/components/ui/button';

export function NotFoundPage() {
    const { t } = useTranslation();
    return (
        <div className="grid min-h-[50dvh] place-items-center text-center">
            <div className="grid gap-4">
                <h1 className="text-2xl font-bold">{t('notFound.title')}</h1>
                <Button asChild>
                    <Link to="/">{t('notFound.home')}</Link>
                </Button>
            </div>
        </div>
    );
}
