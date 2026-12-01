import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { get } from '@/lib/api';
import { useSession } from '@/lib/session-core';
import { PageHeader } from './PageHeader';

export function HomePage() {
    const { t } = useTranslation();
    const { me, can } = useSession();
    const canSettings = can('school.settings.manage');
    const school = useQuery({
        queryKey: ['school'],
        queryFn: () => get<{ setup_completed: boolean }>('/school'),
        enabled: canSettings,
    });

    return (
        <>
            <PageHeader title={t('home.welcome', { name: me?.user.name ?? '' })} />
            {canSettings && school.data && !school.data.setup_completed ? (
                <Card className="mb-6 border-primary/40">
                    <CardHeader>
                        <CardTitle>{t('home.setupTitle')}</CardTitle>
                        <CardDescription>{t('home.setupHelp')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Button asChild>
                            <Link to="/settings/school">{t('home.setupCta')}</Link>
                        </Button>
                    </CardContent>
                </Card>
            ) : null}
            <p className="text-muted-foreground">{t('home.statsSoon')}</p>
        </>
    );
}
