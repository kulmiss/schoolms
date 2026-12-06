<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Onboarding\OnboardingSteps;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Getting started" (brief §3): the person's first steps in this school, done or not, plus the
 * two only their device can tell (the tour, installing the app). The person can hide the list.
 */
final class OnboardingController extends Controller
{
    /** Steps the app reports itself. */
    private const MARKS = ['tour' => 'tour_seen_at', 'install' => 'app_installed_at'];

    public function __construct(private readonly OnboardingSteps $steps, private readonly Access $access, private readonly CurrentSchool $context) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'done' => ['sometimes', 'string', 'in:'.implode(',', array_keys(self::MARKS))],
            'hidden' => ['sometimes', 'boolean'],
        ]);
        $user = $this->currentUser($request);

        if (isset($data['done'])) {
            $column = self::MARKS[$data['done']];
            $user->forceFill([$column => $user->getAttribute($column) ?? now()]);
        }

        if (array_key_exists('hidden', $data)) {
            $user->forceFill(['checklist_hidden_at' => $data['hidden'] ? now() : null]);
        }

        $user->save();

        return response()->json($this->payload($request));
    }

    /**
     * @return array{steps: list<array{key: string, link: string|null, done: bool}>, hidden: bool, tour_seen: bool}
     */
    private function payload(Request $request): array
    {
        $user = $this->currentUser($request);
        $school = $this->context->get() ?? abort(403);
        $membership = $this->access->membership($user) ?? abort(403);

        $steps = [['key' => 'core.tour', 'link' => null, 'done' => $user->tour_seen_at !== null]];

        foreach ($this->steps->for($user, $membership, $school) as $step) {
            $steps[] = $step;
        }

        $steps[] = ['key' => 'core.install', 'link' => '/help/install-the-app', 'done' => $user->app_installed_at !== null];

        return ['steps' => $steps, 'hidden' => $user->checklist_hidden_at !== null, 'tour_seen' => $user->tour_seen_at !== null];
    }
}
