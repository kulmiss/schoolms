<?php

declare(strict_types=1);

namespace Modules\Students\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentDocument;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\StudentScope;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every students route: a student (or their document, guardian link or guardian)
 * outside the person's scope answers "not found", exactly like a student that does not exist (D64).
 */
final class EnforceStudentScope
{
    public function __construct(private readonly StudentScope $scope) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $route = $request->route();

        if (! $user instanceof User || $route === null || $this->scope->seesAll($user)) {
            return $next($request);
        }

        $student = match (true) {
            $route->parameter('student') instanceof Student => $route->parameter('student'),
            $route->parameter('document') instanceof StudentDocument => $route->parameter('document')->student,
            $route->parameter('link') instanceof StudentGuardian => $route->parameter('link')->student,
            default => null,
        };

        $guardian = $route->parameter('guardian');

        $hidden = ($student instanceof Student && ! $this->scope->canSee($user, $student))
            || ($guardian instanceof Guardian && ! $this->scope->canSeeGuardian($user, $guardian))
            || (($route->parameter('document') !== null || $route->parameter('link') !== null) && ! $student instanceof Student);

        abort_if($hidden, 404);

        return $next($request);
    }
}
