<?php

declare(strict_types=1);

namespace Modules\Surveys\Portal;

use App\Models\User;
use App\Portal\PortalCard;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyRecipient;
use Modules\Surveys\SurveyDesk;

/** Portal: surveys waiting for this parent's answer. Shown only when there is one. */
final class SurveysCard implements PortalCard
{
    public function __construct(private readonly SurveyDesk $desk) {}

    public function order(): int
    {
        return 5;
    }

    public function perChild(): bool
    {
        return false;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $waiting = Survey::query()->whereIn('id', SurveyRecipient::query()->where('user_id', $viewer->id)->where('answered', false)->select('survey_id'))
            ->get()->filter(fn (Survey $s): bool => $this->desk->isOpen($s));

        return $waiting->isEmpty() ? null : [
            'title' => 'surveys.portal.title',
            'lines' => [['label' => 'surveys.portal.waiting', 'value' => (string) $waiting->count(), 'tone' => 'bad']],
            'link' => '/portal/surveys',
        ];
    }
}
