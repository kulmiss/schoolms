import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { Button } from '@/components/ui/button';
import { useSession } from '@/lib/session-core';
import { AuthLayout } from './auth/AuthLayout';

export function ChooseSchoolPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { me, chooseSchool } = useSession();
    const schools = me?.schools ?? [];

    return (
        <AuthLayout
            title={t('school.choose')}
            description={schools.length > 0 ? t('school.chooseHelp') : t('school.none')}
        >
            <div className="grid gap-2">
                {schools.map((school) => (
                    <Button
                        key={school.id}
                        variant="outline"
                        size="lg"
                        className="justify-start"
                        onClick={() => void chooseSchool(school.id).then(() => navigate('/'))}
                    >
                        {school.name}
                    </Button>
                ))}
                {schools.length === 0 ? (
                    <Button asChild size="lg">
                        <Link to="/invite">{t('invite.code')}</Link>
                    </Button>
                ) : null}
            </div>
        </AuthLayout>
    );
}
